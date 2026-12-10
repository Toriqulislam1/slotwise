import 'package:flutter/material.dart';

import '../../models/booking_models.dart';
import '../../models/queue_models.dart';
import '../../services/api_client.dart';
import '../../services/customer_service.dart';

class CustomerAppointmentsScreen extends StatefulWidget {
  const CustomerAppointmentsScreen({
    super.key,
    required this.customerService,
    required this.onBookNew,
    required this.onTrackToken,
  });

  final CustomerService customerService;
  final VoidCallback onBookNew;
  final ValueChanged<int> onTrackToken;

  @override
  State<CustomerAppointmentsScreen> createState() =>
      _CustomerAppointmentsScreenState();
}

class _CustomerAppointmentsScreenState
    extends State<CustomerAppointmentsScreen> {
  CustomerDashboardData? _data;
  bool _isLoading = true;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  Future<void> _loadData() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final result = await widget.customerService.fetchAppointments();
      if (!mounted) {
        return;
      }
      setState(() {
        _data = result;
        _isLoading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _errorMessage = e.message;
        _isLoading = false;
      });
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() {
        _errorMessage = 'Failed to load your appointments.';
        _isLoading = false;
      });
    }
  }

  Future<void> _showCancelDialog(AppointmentItem appointment) async {
    final confirmedReason = await showDialog<String>(
      context: context,
      builder: (_) => _CancelAppointmentDialog(appointment: appointment),
    );

    if (confirmedReason == null || !mounted) {
      return;
    }

    try {
      await widget.customerService.cancelAppointment(
        appointmentId: appointment.id,
        reason: confirmedReason,
      );
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            'Appointment ${appointment.referenceCode} has been cancelled.',
          ),
        ),
      );
      await _loadData();
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: const Color(0xFFDC2626),
          content: Text(e.message),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    if (_isLoading && _data == null) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_errorMessage != null && _data == null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(
                Icons.error_outline_rounded,
                size: 44,
                color: Color(0xFFDC2626),
              ),
              const SizedBox(height: 12),
              Text(_errorMessage!, textAlign: TextAlign.center),
              const SizedBox(height: 16),
              FilledButton.icon(
                onPressed: _loadData,
                icon: const Icon(Icons.refresh_rounded),
                label: const Text('Retry'),
              ),
            ],
          ),
        ),
      );
    }

    final data = _data!;
    final isMobile = MediaQuery.sizeOf(context).width < 600;

    return RefreshIndicator(
      onRefresh: _loadData,
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.all(isMobile ? 16 : 24),
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 1080),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 12,
                  runSpacing: 12,
                  children: [
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'My Appointments & Tokens',
                          style: theme.textTheme.headlineSmall?.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const SizedBox(height: 2),
                        const Text(
                          'Track your scheduled visits and live queue tokens',
                          style: TextStyle(color: Color(0xFF64748B)),
                        ),
                      ],
                    ),
                    Wrap(
                      spacing: 10,
                      runSpacing: 8,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        IconButton.outlined(
                          onPressed: _isLoading ? null : _loadData,
                          icon: const Icon(Icons.refresh_rounded),
                          tooltip: 'Refresh',
                        ),
                        FilledButton.icon(
                          onPressed: widget.onBookNew,
                          icon: const Icon(Icons.add_rounded),
                          label: const Text('Book New Appointment'),
                        ),
                      ],
                    ),
                  ],
                ),
                const SizedBox(height: 20),
                if (data.activeTokens.isNotEmpty) ...[
                  _ActiveTokensBanner(
                    tokens: data.activeTokens,
                    onTrackToken: widget.onTrackToken,
                  ),
                  const SizedBox(height: 20),
                ],
                _UpcomingSection(
                  appointments: data.upcomingAppointments,
                  onBookNew: widget.onBookNew,
                  onCancel: _showCancelDialog,
                  onTrackToken: widget.onTrackToken,
                ),
                const SizedBox(height: 20),
                _PastSection(appointments: data.pastAppointments),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _ActiveTokensBanner extends StatelessWidget {
  const _ActiveTokensBanner({
    required this.tokens,
    required this.onTrackToken,
  });

  final List<QueueTokenItem> tokens;
  final ValueChanged<int> onTrackToken;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [Color(0xFF0284C7), Color(0xFF0369A1)],
        ),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Wrap(
        alignment: WrapAlignment.spaceBetween,
        crossAxisAlignment: WrapCrossAlignment.center,
        spacing: 20,
        runSpacing: 16,
        children: [
          ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 400),
            child: const Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Chip(
                  label: Text(
                    'LIVE QUEUE ACTIVE',
                    style: TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w800,
                      color: Color(0xFF0284C7),
                    ),
                  ),
                  backgroundColor: Colors.white,
                  side: BorderSide.none,
                  visualDensity: VisualDensity.compact,
                ),
                SizedBox(height: 8),
                Text(
                  'You Have an Active Queue Token Today',
                  style: TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.w700,
                    color: Colors.white,
                  ),
                ),
                SizedBox(height: 4),
                Text(
                  'Open the live tracker to monitor patients ahead and room calls.',
                  style: TextStyle(color: Colors.white70, fontSize: 13),
                ),
              ],
            ),
          ),
          Wrap(
            spacing: 12,
            runSpacing: 12,
            children: tokens.map((token) {
              final isServing = token.status == 'serving';
              return Container(
                width: 190,
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Column(
                  children: [
                    Text(
                      token.serviceName ?? 'Queue Token',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 12,
                        color: Color(0xFF64748B),
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      token.tokenNumber,
                      style: const TextStyle(
                        fontSize: 30,
                        fontWeight: FontWeight.w900,
                        color: Color(0xFF0284C7),
                      ),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 3,
                      ),
                      decoration: BoxDecoration(
                        color: isServing
                            ? const Color(0xFFDCFCE7)
                            : const Color(0xFFFEF3C7),
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: Text(
                        token.status.toUpperCase(),
                        style: TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w800,
                          color: isServing
                              ? const Color(0xFF15803D)
                              : const Color(0xFFB45309),
                        ),
                      ),
                    ),
                    const SizedBox(height: 10),
                    OutlinedButton.icon(
                      onPressed: () => onTrackToken(token.id),
                      icon: const Icon(Icons.podcasts_rounded, size: 16),
                      label: const Text('Track Turn'),
                      style: OutlinedButton.styleFrom(
                        minimumSize: const Size.fromHeight(36),
                      ),
                    ),
                  ],
                ),
              );
            }).toList(),
          ),
        ],
      ),
    );
  }
}

class _UpcomingSection extends StatelessWidget {
  const _UpcomingSection({
    required this.appointments,
    required this.onBookNew,
    required this.onCancel,
    required this.onTrackToken,
  });

  final List<AppointmentItem> appointments;
  final VoidCallback onBookNew;
  final ValueChanged<AppointmentItem> onCancel;
  final ValueChanged<int> onTrackToken;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            child: Row(
              children: [
                Icon(
                  Icons.event_available_rounded,
                  color: theme.colorScheme.primary,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    'Upcoming Appointments',
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                Chip(
                  label: Text('${appointments.length} Scheduled'),
                  visualDensity: VisualDensity.compact,
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          if (appointments.isEmpty)
            Padding(
              padding: const EdgeInsets.all(36),
              child: Column(
                children: [
                  const Icon(
                    Icons.calendar_today_outlined,
                    size: 40,
                    color: Color(0xFF94A3B8),
                  ),
                  const SizedBox(height: 12),
                  const Text(
                    'No upcoming appointments scheduled',
                    style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16),
                  ),
                  const SizedBox(height: 4),
                  const Text(
                    'Ready to see a doctor or specialist? Book an available slot now.',
                    style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                  ),
                  const SizedBox(height: 14),
                  OutlinedButton.icon(
                    onPressed: onBookNew,
                    icon: const Icon(Icons.add_rounded, size: 18),
                    label: const Text('Book an Appointment'),
                  ),
                ],
              ),
            )
          else
            ListView.separated(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: appointments.length,
              separatorBuilder: (_, _) => const Divider(height: 1),
              itemBuilder: (context, index) {
                final apt = appointments[index];
                return Padding(
                  padding: const EdgeInsets.all(20),
                  child: Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 16,
                    runSpacing: 12,
                    children: [
                      ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 340),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Wrap(
                              spacing: 8,
                              runSpacing: 4,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                Text(
                                  apt.serviceName,
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 15,
                                  ),
                                ),
                                _StatusBadge(status: apt.status),
                              ],
                            ),
                            const SizedBox(height: 6),
                            Text(
                              '${apt.branchName} • ${apt.providerName ?? 'Any Specialist'}'
                              '${apt.providerRoom != null ? ' (${apt.providerRoom})' : ''}',
                              style: const TextStyle(
                                color: Color(0xFF475569),
                                fontSize: 13,
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              'Ref: ${apt.referenceCode}',
                              style: const TextStyle(
                                fontFamily: 'monospace',
                                fontSize: 12,
                                color: Color(0xFF64748B),
                              ),
                            ),
                          ],
                        ),
                      ),
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            apt.formattedDate,
                            style: const TextStyle(fontWeight: FontWeight.w600),
                          ),
                          const SizedBox(height: 4),
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const Icon(
                                Icons.schedule_rounded,
                                size: 15,
                                color: Color(0xFF64748B),
                              ),
                              const SizedBox(width: 4),
                              Text(
                                '${apt.formattedStart} - ${apt.formattedEnd}',
                                style: const TextStyle(
                                  color: Color(0xFF475569),
                                  fontSize: 13,
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (apt.queueTokenId != null &&
                              apt.queueTokenNumber != null)
                            Padding(
                              padding: const EdgeInsets.only(right: 8),
                              child: FilledButton.tonalIcon(
                                onPressed: () =>
                                    onTrackToken(apt.queueTokenId!),
                                icon: const Icon(
                                  Icons.confirmation_number_outlined,
                                  size: 16,
                                ),
                                label: Text(apt.queueTokenNumber!),
                              ),
                            ),
                          if (apt.canBeCancelled)
                            OutlinedButton.icon(
                              onPressed: () => onCancel(apt),
                              icon: const Icon(Icons.cancel_outlined, size: 16),
                              label: const Text('Cancel'),
                              style: OutlinedButton.styleFrom(
                                foregroundColor: const Color(0xFFDC2626),
                                side: const BorderSide(
                                  color: Color(0xFFFECACA),
                                ),
                              ),
                            ),
                        ],
                      ),
                    ],
                  ),
                );
              },
            ),
        ],
      ),
    );
  }
}

class _PastSection extends StatelessWidget {
  const _PastSection({required this.appointments});

  final List<AppointmentItem> appointments;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            child: Row(
              children: [
                const Icon(Icons.history_rounded, color: Color(0xFF64748B)),
                const SizedBox(width: 10),
                Text(
                  'Past History',
                  style: theme.textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          if (appointments.isEmpty)
            const Padding(
              padding: EdgeInsets.all(24),
              child: Center(
                child: Text(
                  'No past appointments found.',
                  style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
                ),
              ),
            )
          else
            ListView.separated(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: appointments.length,
              separatorBuilder: (_, _) => const Divider(height: 1),
              itemBuilder: (context, index) {
                final past = appointments[index];
                return ListTile(
                  contentPadding: const EdgeInsets.symmetric(
                    horizontal: 20,
                    vertical: 6,
                  ),
                  title: Text(
                    past.serviceName,
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                  subtitle: Text(
                    '${past.formattedDate} (${past.formattedStart}) • '
                    '${past.providerName ?? 'N/A'} • Ref: ${past.referenceCode}',
                    style: const TextStyle(fontSize: 13),
                  ),
                  trailing: _StatusBadge(status: past.status),
                );
              },
            ),
        ],
      ),
    );
  }
}

class _StatusBadge extends StatelessWidget {
  const _StatusBadge({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = switch (status) {
      'confirmed' => (const Color(0xFFE0F2FE), const Color(0xFF0369A1)),
      'checked_in' => (const Color(0xFFE0E7FF), const Color(0xFF4338CA)),
      'waiting' => (const Color(0xFFFEF3C7), const Color(0xFFB45309)),
      'serving' => (const Color(0xFFDCFCE7), const Color(0xFF15803D)),
      'completed' => (const Color(0xFFF1F5F9), const Color(0xFF475569)),
      'cancelled' || 'no_show' => (
        const Color(0xFFFEE2E2),
        const Color(0xFFB91C1C),
      ),
      _ => (const Color(0xFFF1F5F9), const Color(0xFF334155)),
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        status.replaceAll('_', ' ').toUpperCase(),
        style: TextStyle(
          color: fg,
          fontSize: 11,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }
}

class _CancelAppointmentDialog extends StatefulWidget {
  const _CancelAppointmentDialog({required this.appointment});

  final AppointmentItem appointment;

  @override
  State<_CancelAppointmentDialog> createState() =>
      _CancelAppointmentDialogState();
}

class _CancelAppointmentDialogState extends State<_CancelAppointmentDialog> {
  final _formKey = GlobalKey<FormState>();
  final _reasonController = TextEditingController();

  @override
  void dispose() {
    _reasonController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final appointment = widget.appointment;

    return AlertDialog(
      title: const Text('Cancel Appointment'),
      content: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Cancel ${appointment.serviceName} on '
              '${appointment.formattedDate} at ${appointment.formattedStart}?',
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _reasonController,
              autofocus: true,
              decoration: const InputDecoration(
                labelText: 'Reason for Cancellation',
                hintText: 'e.g. Schedule conflict, feeling better',
              ),
              validator: (value) {
                if (value == null || value.trim().isEmpty) {
                  return 'Please provide a reason.';
                }
                return null;
              },
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Keep Appointment'),
        ),
        FilledButton(
          style: FilledButton.styleFrom(
            backgroundColor: const Color(0xFFDC2626),
          ),
          onPressed: () {
            if (_formKey.currentState!.validate()) {
              Navigator.of(context).pop(_reasonController.text.trim());
            }
          },
          child: const Text('Confirm Cancellation'),
        ),
      ],
    );
  }
}
