import 'dart:async';

import 'package:flutter/material.dart';

import '../../models/booking_models.dart';
import '../../models/operations_models.dart';
import '../../models/queue_models.dart';
import '../../services/api_client.dart';
import '../../services/provider_service.dart';

class ProviderQueueScreen extends StatefulWidget {
  const ProviderQueueScreen({
    super.key,
    required this.providerService,
    this.pollInterval = const Duration(seconds: 8),
  });

  final ProviderService providerService;
  final Duration? pollInterval;

  @override
  State<ProviderQueueScreen> createState() => _ProviderQueueScreenState();
}

class _ProviderQueueScreenState extends State<ProviderQueueScreen> {
  ProviderQueueData? _data;
  int? _selectedProviderId;
  bool _isLoading = true;
  bool _isActionBusy = false;
  String? _errorMessage;
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    _loadQueue();

    if (widget.pollInterval != null) {
      _pollTimer = Timer.periodic(widget.pollInterval!, (_) {
        _loadQueue(silent: true);
      });
    }
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    super.dispose();
  }

  Future<void> _loadQueue({bool silent = false}) async {
    if (!silent) {
      setState(() {
        _isLoading = true;
        _errorMessage = null;
      });
    }

    try {
      final result = await widget.providerService.fetchQueue(
        providerId: _selectedProviderId,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _data = result;
        _selectedProviderId = result.provider.id;
        _isLoading = false;
        _errorMessage = null;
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
        _errorMessage = 'Failed to load provider consultation queue.';
        _isLoading = false;
      });
    }
  }

  Future<void> _runAction(Future<String> Function() action) async {
    setState(() {
      _isActionBusy = true;
    });

    try {
      final message = await action();
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(message)),
      );
      await _loadQueue(silent: true);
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
    } finally {
      if (mounted) {
        setState(() {
          _isActionBusy = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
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
              Text(_errorMessage!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              FilledButton.icon(
                onPressed: _loadQueue,
                icon: const Icon(Icons.refresh_rounded),
                label: const Text('Retry'),
              ),
            ],
          ),
        ),
      );
    }

    final data = _data!;
    final width = MediaQuery.sizeOf(context).width;
    final isMobile = width < 600;
    final isTwoCol = width >= 1020;
    final theme = Theme.of(context);

    final roomColumn = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _CurrentlyInRoomCard(
          token: data.currentlyServing,
          isBusy: _isActionBusy,
          onComplete: (token) => _runAction(
            () => widget.providerService.completeToken(
              token.id,
              providerId: data.canSwitchProvider ? _selectedProviderId : null,
            ),
          ),
        ),
        const SizedBox(height: 20),
        _ProviderWaitingCard(waitingTokens: data.waitingTokens),
      ],
    );

    final rosterCard = _ProviderAppointmentsCard(
      appointments: data.todayAppointments,
    );

    return RefreshIndicator(
      onRefresh: () => _loadQueue(),
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.all(isMobile ? 16 : 24),
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 1320),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 16,
                  runSpacing: 12,
                  children: [
                    ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 560),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            data.provider.name,
                            style: theme.textTheme.headlineSmall?.copyWith(
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const SizedBox(height: 6),
                          Wrap(
                            spacing: 8,
                            runSpacing: 6,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              if (data.provider.specialization != null)
                                Chip(
                                  label: Text(data.provider.specialization!),
                                  visualDensity: VisualDensity.compact,
                                ),
                              Text(
                                '${data.provider.roomNumber ?? 'Consultation Suite'} • ${data.branch.name}',
                                style: const TextStyle(
                                  color: Color(0xFF64748B),
                                  fontSize: 13,
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                    Wrap(
                      spacing: 10,
                      runSpacing: 10,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        if (data.canSwitchProvider && data.providers.length > 1)
                          ConstrainedBox(
                            constraints: const BoxConstraints(maxWidth: 320),
                            child: DropdownButtonFormField<int>(
                              key: ValueKey(_selectedProviderId),
                              initialValue: _selectedProviderId,
                              isExpanded: true,
                              decoration: const InputDecoration(
                                labelText: 'Specialist',
                                contentPadding: EdgeInsets.symmetric(
                                  horizontal: 12,
                                  vertical: 10,
                                ),
                              ),
                              items: data.providers.map((provider) {
                                final label = provider.specialization != null
                                    ? '${provider.name} — ${provider.specialization}'
                                    : provider.name;
                                return DropdownMenuItem<int>(
                                  value: provider.id,
                                  child: Text(
                                    label,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                );
                              }).toList(),
                              onChanged: (value) {
                                if (value != null &&
                                    value != _selectedProviderId) {
                                  setState(() {
                                    _selectedProviderId = value;
                                  });
                                  _loadQueue();
                                }
                              },
                            ),
                          ),
                        IconButton.outlined(
                          onPressed: _isLoading ? null : () => _loadQueue(),
                          icon: const Icon(Icons.refresh_rounded),
                          tooltip: 'Refresh queue',
                        ),
                        FilledButton.icon(
                          onPressed: _isActionBusy
                              ? null
                              : () => _runAction(
                                  () => widget.providerService.callNext(
                                    providerId: data.canSwitchProvider
                                        ? _selectedProviderId
                                        : null,
                                  ),
                                ),
                          style: FilledButton.styleFrom(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 20,
                              vertical: 14,
                            ),
                          ),
                          icon: const Icon(Icons.campaign_rounded, size: 18),
                          label: const Text('Call Next Patient'),
                        ),
                      ],
                    ),
                  ],
                ),
                const SizedBox(height: 20),
                if (isTwoCol)
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Expanded(flex: 5, child: roomColumn),
                      const SizedBox(width: 20),
                      Expanded(flex: 7, child: rosterCard),
                    ],
                  )
                else ...[
                  roomColumn,
                  const SizedBox(height: 20),
                  rosterCard,
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _CurrentlyInRoomCard extends StatelessWidget {
  const _CurrentlyInRoomCard({
    required this.token,
    required this.isBusy,
    required this.onComplete,
  });

  final QueueTokenItem? token;
  final bool isBusy;
  final ValueChanged<QueueTokenItem> onComplete;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            color: theme.colorScheme.primary,
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
            child: const Row(
              children: [
                Icon(Icons.personal_injury_outlined, color: Colors.white),
                SizedBox(width: 10),
                Expanded(
                  child: Text(
                    'Currently in Room',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                      fontSize: 16,
                    ),
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(24),
            child: token == null
                ? const Padding(
                    padding: EdgeInsets.symmetric(vertical: 28),
                    child: Column(
                      children: [
                        Icon(
                          Icons.monitor_heart_outlined,
                          size: 44,
                          color: Color(0xFF94A3B8),
                        ),
                        SizedBox(height: 12),
                        Text(
                          'No patient currently inside the room',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 16,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        SizedBox(height: 4),
                        Text(
                          'Click "Call Next Patient" to summon the next patient in queue.',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            color: Color(0xFF64748B),
                            fontSize: 13,
                          ),
                        ),
                      ],
                    ),
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Center(
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 4,
                          ),
                          decoration: BoxDecoration(
                            color: const Color(0xFFDCFCE7),
                            borderRadius: BorderRadius.circular(20),
                          ),
                          child: const Text(
                            'IN CONSULTATION',
                            style: TextStyle(
                              color: Color(0xFF15803D),
                              fontWeight: FontWeight.w800,
                              fontSize: 12,
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),
                      FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(
                          token!.tokenNumber,
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 54,
                            fontWeight: FontWeight.w900,
                            color: theme.colorScheme.primary,
                          ),
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        token!.customerName ?? 'Patient',
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          fontSize: 20,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      if (token!.serviceName != null)
                        Text(
                          token!.serviceName!,
                          textAlign: TextAlign.center,
                          style: const TextStyle(color: Color(0xFF64748B)),
                        ),
                      const SizedBox(height: 16),
                      Container(
                        padding: const EdgeInsets.all(14),
                        decoration: BoxDecoration(
                          color: const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: const Color(0xFFE2E8F0)),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            if (token!.servingStartTime != null)
                              Text(
                                'Started: ${token!.servingStartTime}',
                                style: const TextStyle(
                                  fontSize: 13,
                                  color: Color(0xFF475569),
                                ),
                              ),
                            if (token!.appointmentReference != null) ...[
                              const SizedBox(height: 4),
                              Text(
                                'Ref Code: ${token!.appointmentReference}',
                                style: const TextStyle(
                                  fontSize: 13,
                                  fontFamily: 'monospace',
                                  color: Color(0xFF475569),
                                ),
                              ),
                            ],
                            if (token!.appointmentNotes != null &&
                                token!.appointmentNotes!.isNotEmpty) ...[
                              const SizedBox(height: 8),
                              Text(
                                'Complaint: ${token!.appointmentNotes}',
                                style: const TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                      const SizedBox(height: 18),
                      FilledButton.icon(
                        onPressed: isBusy ? null : () => onComplete(token!),
                        style: FilledButton.styleFrom(
                          backgroundColor: const Color(0xFF16A34A),
                          padding: const EdgeInsets.symmetric(vertical: 15),
                        ),
                        icon: const Icon(Icons.check_circle_rounded),
                        label: const Text('Finish Consultation & Complete'),
                      ),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

class _ProviderWaitingCard extends StatelessWidget {
  const _ProviderWaitingCard({required this.waitingTokens});

  final List<QueueTokenItem> waitingTokens;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
            child: Row(
              children: [
                const Icon(Icons.groups_rounded, color: Color(0xFFD97706)),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    'Waiting in Lobby for You',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                Chip(
                  label: Text('${waitingTokens.length} Waiting'),
                  visualDensity: VisualDensity.compact,
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          if (waitingTokens.isEmpty)
            const Padding(
              padding: EdgeInsets.all(24),
              child: Center(
                child: Text(
                  'No patients currently waiting.',
                  style: TextStyle(color: Color(0xFF64748B)),
                ),
              ),
            )
          else
            ListView.separated(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: waitingTokens.length,
              separatorBuilder: (_, _) => const Divider(height: 1),
              itemBuilder: (context, index) {
                final token = waitingTokens[index];
                return ListTile(
                  leading: CircleAvatar(
                    backgroundColor: const Color(0xFF0F172A),
                    foregroundColor: Colors.white,
                    radius: 22,
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Padding(
                        padding: const EdgeInsets.all(4),
                        child: Text(
                          token.tokenNumber,
                          style: const TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ),
                    ),
                  ),
                  title: Text(
                    token.customerName ?? 'Guest',
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                  subtitle: Text(token.serviceName ?? ''),
                  trailing: Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      color: token.priority == 1
                          ? const Color(0xFFE0F2FE)
                          : const Color(0xFFF1F5F9),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                      token.priorityLabel.toUpperCase(),
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w700,
                        color: token.priority == 1
                            ? const Color(0xFF0369A1)
                            : const Color(0xFF475569),
                      ),
                    ),
                  ),
                );
              },
            ),
        ],
      ),
    );
  }
}

class _ProviderAppointmentsCard extends StatelessWidget {
  const _ProviderAppointmentsCard({required this.appointments});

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
                Icon(
                  Icons.calendar_month_rounded,
                  color: theme.colorScheme.primary,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    "Today's Scheduled Appointments",
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                Chip(
                  label: Text('${appointments.length} Total Today'),
                  visualDensity: VisualDensity.compact,
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          if (appointments.isEmpty)
            const Padding(
              padding: EdgeInsets.all(36),
              child: Center(
                child: Text(
                  'No scheduled appointments rostered for today.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: Color(0xFF64748B)),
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
                final apt = appointments[index];
                return Padding(
                  padding: const EdgeInsets.all(16),
                  child: Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 12,
                    runSpacing: 8,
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
                                  apt.formattedStart,
                                  style: TextStyle(
                                    fontWeight: FontWeight.w800,
                                    color: theme.colorScheme.primary,
                                  ),
                                ),
                                Text(
                                  apt.customerName ?? 'Patient',
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 15,
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 4),
                            Text(
                              '${apt.serviceName} (${apt.durationMinutes} min)',
                              style: const TextStyle(
                                fontSize: 13,
                                color: Color(0xFF475569),
                              ),
                            ),
                            if (apt.customerPhone != null)
                              Text(
                                apt.customerPhone!,
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: Color(0xFF64748B),
                                ),
                              ),
                          ],
                        ),
                      ),
                      Wrap(
                        spacing: 8,
                        runSpacing: 6,
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 10,
                              vertical: 4,
                            ),
                            decoration: BoxDecoration(
                              color: const Color(0xFFE0F2FE),
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Text(
                              apt.status.replaceAll('_', ' ').toUpperCase(),
                              style: const TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w700,
                                color: Color(0xFF0369A1),
                              ),
                            ),
                          ),
                          if (apt.queueTokenNumber != null)
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 10,
                                vertical: 4,
                              ),
                              decoration: BoxDecoration(
                                color: const Color(0xFF0F172A),
                                borderRadius: BorderRadius.circular(20),
                              ),
                              child: Text(
                                apt.queueTokenNumber!,
                                style: const TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w700,
                                  color: Colors.white,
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
