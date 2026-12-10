import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../l10n/app_localizations.dart';
import '../api/api_exception.dart';
import '../api/models.dart';
import '../state/providers.dart';
import 'client_detail_screen.dart';
import 'errors.dart';
import 'widgets.dart';

class AppointmentDetailScreen extends ConsumerStatefulWidget {
  const AppointmentDetailScreen({super.key, required this.appointment});
  final Appointment appointment;

  @override
  ConsumerState<AppointmentDetailScreen> createState() => _AppointmentDetailScreenState();
}

class _AppointmentDetailScreenState extends ConsumerState<AppointmentDetailScreen> {
  bool _busy = false;

  Future<void> _act({required bool confirm}) async {
    final l = AppLocalizations.of(context);
    final ok = await askConfirm(
      context,
      title: confirm ? l.confirmDialogTitle : l.cancelDialogTitle,
      body: confirm ? l.confirmDialogBody : l.cancelDialogBody,
    );
    if (!ok || !mounted) return;
    setState(() => _busy = true);
    try {
      final org = currentOrgId(ref);
      final api = ref.read(apiProvider);
      if (confirm) {
        await api.confirmAppointment(org, widget.appointment.id);
      } else {
        await api.cancelAppointment(org, widget.appointment.id);
      }
      ref.invalidate(scheduleProvider);
      if (!mounted) return;
      final msg = confirm ? l.confirmedOk : l.cancelledOk;
      final messenger = ScaffoldMessenger.of(context);
      Navigator.of(context).pop();
      messenger.showSnackBar(SnackBar(content: Text(msg)));
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _busy = false);
      showSnack(context, errorMessage(l, e));
      // Konflikt/stanje se promijenilo na serveru: osvjezi raspored.
      if (e.kind == ApiErrorKind.conflict || e.kind == ApiErrorKind.validation) ref.invalidate(scheduleProvider);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = AppLocalizations.of(context);
    final a = widget.appointment;
    Widget row(String label, String? value) => value == null || value.isEmpty
        ? const SizedBox.shrink()
        : ListTile(dense: true, title: Text(label, style: Theme.of(context).textTheme.labelMedium), subtitle: Text(value, style: Theme.of(context).textTheme.bodyLarge));
    return Scaffold(
      appBar: AppBar(title: Text(l.appointmentDetail)),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Row(children: [StatusChip(status: a.status)]),
        const SizedBox(height: 8),
        row(l.client, a.patientName ?? l.unnamedClient),
        row(l.time, timeRange(a)),
        row(l.service, a.service),
        row(l.provider, a.provider),
        if (a.alertsCount > 0) row(l.alertsCount(a.alertsCount), a.hasCriticalAlert ? l.criticalAlert : null),
        if (a.recordId != null)
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
              icon: const Icon(Icons.person_search_outlined),
              label: Text(l.openClient),
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(builder: (_) => ClientDetailScreen(recordId: a.recordId!)),
              ),
            ),
          ),
        const SizedBox(height: 16),
        if (a.canConfirm)
          FilledButton(onPressed: _busy ? null : () => _act(confirm: true), child: Text(l.confirmAppointment)),
        if (a.canCancel) ...[
          const SizedBox(height: 8),
          OutlinedButton(
            style: OutlinedButton.styleFrom(
              minimumSize: const Size.fromHeight(48),
              foregroundColor: Theme.of(context).colorScheme.error,
            ),
            onPressed: _busy ? null : () => _act(confirm: false),
            child: Text(l.cancelAppointment),
          ),
        ],
      ]),
    );
  }
}
