import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../l10n/app_localizations.dart';
import '../api/api_exception.dart';
import '../api/models.dart';
import '../state/providers.dart';
import 'widgets.dart';

class AccountScreen extends ConsumerWidget {
  const AccountScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = AppLocalizations.of(context);
    final org = ref.watch(activeOrgProvider);
    final count = ref.watch(engagementsProvider).valueOrNull?.length ?? 0;
    final host = Uri.tryParse(ref.watch(baseUrlProvider))?.host ?? '';
    return Scaffold(
      appBar: AppBar(title: Text(l.settingsTitle)),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Card(
          child: ListTile(
            leading: const Icon(Icons.business_outlined),
            title: Text(org?.name ?? ''),
            subtitle: Text(org?.role == null ? l.organization : '${l.organization} - ${l.roleLabel(org!.role!)}'),
          ),
        ),
        if (count > 1)
          Card(
            child: ListTile(
              leading: const Icon(Icons.swap_horiz),
              title: Text(l.switchOrg),
              onTap: () => ref.read(selectedOrgProvider.notifier).select(null),
            ),
          ),
        Card(
          child: ListTile(
            leading: Icon(Icons.logout, color: Theme.of(context).colorScheme.error),
            title: Text(l.signOut),
            onTap: () async {
              final ok = await askConfirm(context, title: l.signOutConfirm, body: '');
              if (ok) await ref.read(authProvider.notifier).logout();
            },
          ),
        ),
        const _DeleteAccountCard(),
        const SizedBox(height: 16),
        Center(child: Text(l.serverLabel(host), style: Theme.of(context).textTheme.bodySmall)),
      ]),
    );
  }
}

/// Brisanje naloga unutar aplikacije (Google Play): zakazuje brisanje uz grace period, otkazivo.
class _DeleteAccountCard extends ConsumerStatefulWidget {
  const _DeleteAccountCard();

  @override
  ConsumerState<_DeleteAccountCard> createState() => _DeleteAccountCardState();
}

class _DeleteAccountCardState extends ConsumerState<_DeleteAccountCard> {
  AccountDeletion? _state;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final s = await ref.read(apiProvider).deletionStatus();
      if (mounted) setState(() => _state = s);
    } catch (_) {/* kartica ostaje na zadanom stanju */}
  }

  String _date(DateTime d) => '${d.day.toString().padLeft(2, '0')}.${d.month.toString().padLeft(2, '0')}.${d.year}.';

  void _snack(String text) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));

  Future<void> _request() async {
    final l = AppLocalizations.of(context);
    final phrase = _state?.phrase ?? 'OBRISI';
    final days = _state?.graceDays ?? 14;
    final controller = TextEditingController();
    final typed = await showDialog<String>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(l.deleteAccount),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(l.deleteAccountBody(days, phrase)),
          const SizedBox(height: 12),
          TextField(controller: controller, autocorrect: false, decoration: InputDecoration(hintText: l.deleteAccountPhraseHint(phrase))),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c), child: Text(l.dismiss)),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Theme.of(c).colorScheme.error),
            onPressed: () => Navigator.pop(c, controller.text),
            child: Text(l.deleteAccountConfirmButton),
          ),
        ],
      ),
    );
    controller.dispose();
    if (typed == null || !mounted) return;
    setState(() => _busy = true);
    try {
      final s = await ref.read(apiProvider).requestDeletion(typed);
      if (mounted) setState(() => _state = s);
    } on ApiException catch (e) {
      _snack(switch (e.code) {
        'wrong_confirmation' => l.deleteAccountWrongPhrase,
        'blocked_upcoming_appointments' => l.deleteAccountBlockedUpcoming,
        'blocked_active_subscription' => l.deleteAccountBlockedSubscription,
        _ => l.deleteAccountFailed,
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _cancel() async {
    final l = AppLocalizations.of(context);
    setState(() => _busy = true);
    try {
      final s = await ref.read(apiProvider).cancelDeletion();
      if (mounted) setState(() => _state = s);
    } on ApiException {
      _snack(l.deleteAccountFailed);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = AppLocalizations.of(context);
    final scheduled = _state?.scheduled == true;
    final when = _state?.scheduledFor;
    return Card(
      child: ListTile(
        leading: Icon(Icons.delete_forever_outlined, color: Theme.of(context).colorScheme.error),
        title: Text(scheduled ? l.deleteAccountCancel : l.deleteAccount),
        subtitle: scheduled && when != null ? Text(l.deleteAccountScheduled(_date(when))) : null,
        enabled: !_busy,
        onTap: scheduled ? _cancel : _request,
      ),
    );
  }
}
