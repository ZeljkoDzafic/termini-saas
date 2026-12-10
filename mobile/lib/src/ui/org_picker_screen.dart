import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../l10n/app_localizations.dart';
import '../state/providers.dart';
import 'widgets.dart';

class OrgPickerScreen extends ConsumerWidget {
  const OrgPickerScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = AppLocalizations.of(context);
    final list = ref.watch(engagementsProvider).valueOrNull ?? const [];
    return Scaffold(
      appBar: AppBar(
        title: Text(l.chooseOrgTitle),
        actions: [
          IconButton(
            tooltip: l.signOut,
            icon: const Icon(Icons.logout),
            onPressed: () => ref.read(authProvider.notifier).logout(),
          ),
        ],
      ),
      body: list.isEmpty
          ? EmptyView(icon: Icons.business_outlined, message: l.chooseOrgEmpty)
          : ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: list.length,
              separatorBuilder: (_, __) => const SizedBox(height: 8),
              itemBuilder: (c, i) {
                final e = list[i];
                return Card(
                  child: ListTile(
                    leading: const Icon(Icons.business_outlined),
                    title: Text(e.name),
                    subtitle: e.role == null ? null : Text(l.roleLabel(e.role!)),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => ref.read(selectedOrgProvider.notifier).select(e.organizationId),
                  ),
                );
              },
            ),
    );
  }
}
