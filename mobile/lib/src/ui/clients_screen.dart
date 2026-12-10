import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../l10n/app_localizations.dart';
import '../api/api_exception.dart';
import '../api/models.dart';
import '../state/providers.dart';
import 'client_detail_screen.dart';
import 'widgets.dart';

class ClientsScreen extends ConsumerStatefulWidget {
  const ClientsScreen({super.key});

  @override
  ConsumerState<ClientsScreen> createState() => _ClientsScreenState();
}

class _ClientsScreenState extends ConsumerState<ClientsScreen> {
  final _controller = TextEditingController();
  Timer? _debounce;
  final List<ClientSummary> _items = [];
  ClientPage? _last;
  bool _loading = false;
  Object? _error;
  String _query = '';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load(reset: true));
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _controller.dispose();
    super.dispose();
  }

  Future<void> _load({required bool reset}) async {
    final org = ref.read(activeOrgProvider);
    if (org == null) return;
    setState(() {
      _loading = true;
      _error = null;
      if (reset) {
        _items.clear();
        _last = null;
      }
    });
    final q = _query;
    try {
      final page = await ref.read(apiProvider).clients(org.organizationId, search: q, page: reset ? 1 : (_last?.page ?? 0) + 1);
      if (!mounted || q != _query) return;
      setState(() {
        _items.addAll(page.items);
        _last = page;
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e;
        _loading = false;
      });
    }
  }

  void _onChanged(String v) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      _query = v.trim();
      _load(reset: true);
    });
  }

  @override
  Widget build(BuildContext context) {
    final l = AppLocalizations.of(context);
    // Promjena organizacije -> nova pretraga.
    ref.listen(activeOrgProvider, (prev, next) {
      if (prev?.organizationId != next?.organizationId) _load(reset: true);
    });
    return Scaffold(
      appBar: AppBar(title: Text(l.clientsTitle)),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.all(16),
          child: TextField(
            controller: _controller,
            onChanged: _onChanged,
            textInputAction: TextInputAction.search,
            decoration: InputDecoration(
              prefixIcon: const Icon(Icons.search),
              hintText: l.searchHint,
              isDense: true,
            ),
          ),
        ),
        Expanded(child: _body(l)),
      ]),
    );
  }

  Widget _body(AppLocalizations l) {
    if (_error != null && _items.isEmpty) return ErrorView(error: _error!, onRetry: () => _load(reset: true));
    if (_loading && _items.isEmpty) return const Center(child: CircularProgressIndicator());
    if (_items.isEmpty) return EmptyView(icon: Icons.people_outline, message: l.clientsEmpty);
    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
      itemCount: _items.length + ((_last?.hasMore ?? false) ? 1 : 0),
      separatorBuilder: (_, __) => const SizedBox(height: 8),
      itemBuilder: (c, i) {
        if (i == _items.length) {
          return Center(
            child: _loading
                ? const CircularProgressIndicator()
                : OutlinedButton(onPressed: () => _load(reset: false), child: Text(l.loadMore)),
          );
        }
        final it = _items[i];
        return Card(
          child: ListTile(
            leading: const CircleAvatar(child: Icon(Icons.person_outline)),
            title: Text(it.patientName ?? l.unnamedClient),
            subtitle: it.localRecordNumber == null ? null : Text(l.recordNumber(it.localRecordNumber!)),
            trailing: it.alertsCount > 0 ? Badge(label: Text('${it.alertsCount}')) : null,
            onTap: () => Navigator.of(context).push(
              MaterialPageRoute<void>(builder: (_) => ClientDetailScreen(recordId: it.id)),
            ),
          ),
        );
      },
    );
  }
}
