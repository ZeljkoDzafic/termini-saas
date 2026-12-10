import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../l10n/app_localizations.dart';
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
        const SizedBox(height: 16),
        Center(child: Text(l.serverLabel(host), style: Theme.of(context).textTheme.bodySmall)),
      ]),
    );
  }
}
