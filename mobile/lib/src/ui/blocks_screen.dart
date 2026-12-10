import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../l10n/app_localizations.dart';
import '../api/api_exception.dart';
import '../state/providers.dart';
import 'errors.dart';
import 'widgets.dart';

String blockTypeLabel(AppLocalizations l, String? t) => switch (t) {
      'annual_leave' => l.typeAnnualLeave,
      'sick' => l.typeSick,
      'training' => l.typeTraining,
      _ => l.typeOther,
    };

String _fmt(String locale, String? iso) {
  final d = iso == null ? null : DateTime.tryParse(iso);
  return d == null ? '' : DateFormat.yMMMd(locale).add_Hm().format(d.toLocal());
}

class BlocksScreen extends ConsumerWidget {
  const BlocksScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = AppLocalizations.of(context);
    final blocks = ref.watch(blocksProvider);
    final locale = Localizations.localeOf(context).toString();
    return Scaffold(
      appBar: AppBar(title: Text(l.blocksTitle)),
      floatingActionButton: FloatingActionButton.extended(
        icon: const Icon(Icons.add),
        label: Text(l.addBlock),
        onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const AddBlockScreen())),
      ),
      body: blocks.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(blocksProvider)),
        data: (list) => RefreshIndicator(
          onRefresh: () async => ref.refresh(blocksProvider.future),
          child: list.isEmpty
              ? ListView(children: [const SizedBox(height: 80), EmptyView(icon: Icons.event_available_outlined, message: l.blocksEmpty)])
              : ListView.separated(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 88),
                  itemCount: list.length,
                  separatorBuilder: (_, __) => const SizedBox(height: 8),
                  itemBuilder: (c, i) {
                    final b = list[i];
                    return Card(
                      child: ListTile(
                        leading: const Icon(Icons.block_outlined),
                        title: Text(blockTypeLabel(l, b.type)),
                        subtitle: Text([
                          '${_fmt(locale, b.startsAt)} - ${_fmt(locale, b.endsAt)}',
                          if (b.note != null && b.note!.isNotEmpty) b.note!,
                        ].join('\n')),
                        isThreeLine: b.note != null && b.note!.isNotEmpty,
                      ),
                    );
                  },
                ),
        ),
      ),
    );
  }
}

class AddBlockScreen extends ConsumerStatefulWidget {
  const AddBlockScreen({super.key});

  @override
  ConsumerState<AddBlockScreen> createState() => _AddBlockScreenState();
}

class _AddBlockScreenState extends ConsumerState<AddBlockScreen> {
  String _type = 'other';
  late DateTime _start = _roundedNow();
  late DateTime _end = _start.add(const Duration(hours: 1));
  final _note = TextEditingController();
  bool _busy = false;
  String? _error;

  static DateTime _roundedNow() {
    final n = DateTime.now();
    return DateTime(n.year, n.month, n.day, n.hour + 1);
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<DateTime?> _pick(DateTime initial) async {
    final d = await showDatePicker(context: context, initialDate: initial, firstDate: DateTime(2020), lastDate: DateTime(2100));
    if (d == null || !mounted) return null;
    final t = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(initial));
    if (t == null) return null;
    return DateTime(d.year, d.month, d.day, t.hour, t.minute);
  }

  Future<void> _save() async {
    final l = AppLocalizations.of(context);
    if (!_end.isAfter(_start)) {
      setState(() => _error = l.endBeforeStart);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final r = await ref.read(apiProvider).createBlock(currentOrgId(ref), startsAt: _start, endsAt: _end, type: _type, note: _note.text);
      ref.invalidate(blocksProvider);
      ref.invalidate(scheduleProvider);
      if (!mounted) return;
      final messenger = ScaffoldMessenger.of(context);
      Navigator.of(context).pop();
      messenger.showSnackBar(SnackBar(content: Text(r.clipped ? l.blockSavedClipped : l.blockSaved)));
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = errorMessage(l, e);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).toString();
    final f = DateFormat.yMMMd(locale).add_Hm();
    return Scaffold(
      appBar: AppBar(title: Text(l.addBlock)),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        if (_error != null)
          Container(
            margin: const EdgeInsets.only(bottom: 16),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(color: Theme.of(context).colorScheme.errorContainer, borderRadius: BorderRadius.circular(12)),
            child: Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.onErrorContainer)),
          ),
        DropdownButtonFormField<String>(
          initialValue: _type,
          decoration: InputDecoration(labelText: l.blockType),
          items: [for (final t in const ['annual_leave', 'sick', 'training', 'other']) DropdownMenuItem(value: t, child: Text(blockTypeLabel(l, t)))],
          onChanged: (v) => setState(() => _type = v ?? 'other'),
        ),
        const SizedBox(height: 12),
        ListTile(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12), side: BorderSide(color: Theme.of(context).colorScheme.outline)),
          title: Text(l.startsAt),
          subtitle: Text(f.format(_start)),
          trailing: const Icon(Icons.edit_calendar_outlined),
          onTap: () async {
            final v = await _pick(_start);
            if (v != null) {
              setState(() {
                _start = v;
                if (!_end.isAfter(_start)) _end = _start.add(const Duration(hours: 1));
              });
            }
          },
        ),
        const SizedBox(height: 12),
        ListTile(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12), side: BorderSide(color: Theme.of(context).colorScheme.outline)),
          title: Text(l.endsAt),
          subtitle: Text(f.format(_end)),
          trailing: const Icon(Icons.edit_calendar_outlined),
          onTap: () async {
            final v = await _pick(_end);
            if (v != null) setState(() => _end = v);
          },
        ),
        const SizedBox(height: 12),
        TextField(controller: _note, maxLength: 300, decoration: InputDecoration(labelText: l.noteOptional)),
        const SizedBox(height: 8),
        FilledButton(onPressed: _busy ? null : _save, child: Text(l.save)),
      ]),
    );
  }
}
