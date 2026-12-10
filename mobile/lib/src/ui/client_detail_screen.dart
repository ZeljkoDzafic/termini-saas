import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../l10n/app_localizations.dart';
import '../state/providers.dart';
import 'widgets.dart';

/// Kratki pregled klijenta: samo ono sto API vrati kao sazetak (ime, broj kartona, sazete napomene).
class ClientDetailScreen extends ConsumerWidget {
  const ClientDetailScreen({super.key, required this.recordId});
  final String recordId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = AppLocalizations.of(context);
    final detail = ref.watch(clientDetailProvider(recordId));
    return Scaffold(
      appBar: AppBar(title: Text(l.clientDetail)),
      body: detail.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(clientDetailProvider(recordId))),
        data: (c) => ListView(padding: const EdgeInsets.all(16), children: [
          Text(c.patientName ?? l.unnamedClient, style: Theme.of(context).textTheme.headlineSmall),
          if (c.localRecordNumber != null) Text(l.recordNumber(c.localRecordNumber!)),
          if (c.status != null) ...[const SizedBox(height: 8), Align(alignment: Alignment.centerLeft, child: Chip(label: Text(c.status!)))],
          const SizedBox(height: 16),
          Text(l.clientAlertsTitle, style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
          if (c.alertsCount == 0)
            Text(l.clientNoAlerts)
          else if (c.alerts.isEmpty)
            Text(l.alertsCount(c.alertsCount))
          else
            for (final a in c.alerts)
              Card(child: ListTile(leading: const Icon(Icons.info_outline), title: Text(a))),
        ]),
      ),
    );
  }
}
