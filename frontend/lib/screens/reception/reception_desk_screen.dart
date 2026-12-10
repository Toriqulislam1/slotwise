import 'dart:async';

import 'package:flutter/material.dart';

import '../../models/booking_models.dart';
import '../../models/operations_models.dart';
import '../../models/queue_models.dart';
import '../../services/api_client.dart';
import '../../services/reception_service.dart';

class ReceptionDeskScreen extends StatefulWidget {
  const ReceptionDeskScreen({
    super.key,
    required this.receptionService,
    this.pollInterval = const Duration(seconds: 8),
  });

  final ReceptionService receptionService;
  final Duration? pollInterval;

  @override
  State<ReceptionDeskScreen> createState() => _ReceptionDeskScreenState();
}

class _ReceptionDeskScreenState extends State<ReceptionDeskScreen> {
  final _searchController = TextEditingController();

  ReceptionDeskData? _data;
  int? _selectedBranchId;
  bool _isLoading = true;
  bool _isActionBusy = false;
  String? _errorMessage;
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    _loadDesk();

    if (widget.pollInterval != null) {
      _pollTimer = Timer.periodic(widget.pollInterval!, (_) {
        _loadDesk(silent: true);
      });
    }
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadDesk({bool silent = false}) async {
    if (!silent) {
      setState(() {
        _isLoading = true;
        _errorMessage = null;
      });
    }

    try {
      final result = await widget.receptionService.fetchDesk(
        branchId: _selectedBranchId,
        search: _searchController.text,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _data = result;
        _selectedBranchId = result.branch.id;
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
        _errorMessage = 'Failed to load reception desk data.';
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
      await _loadDesk(silent: true);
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

  Future<void> _openWalkInDialog() async {
    final data = _data;
    if (data == null) {
      return;
    }

    final result = await showDialog<_WalkInResult>(
      context: context,
      builder: (_) => _WalkInDialog(
        services: data.services,
        providers: data.providers,
      ),
    );

    if (result == null || !mounted) {
      return;
    }

    await _runAction(
      () => widget.receptionService.createWalkIn(
        branchId: data.branch.id,
        serviceId: result.serviceId,
        customerName: result.customerName,
        customerPhone: result.customerPhone,
        providerId: result.providerId,
      ),
    );
  }

  Future<void> _openCallNextDialog() async {
    final data = _data;
    if (data == null) {
      return;
    }

    final result = await showDialog<_CallNextResult>(
      context: context,
      builder: (_) => _CallNextDialog(
        counters: data.counters,
        services: data.services,
      ),
    );

    if (result == null || !mounted) {
      return;
    }

    await _runAction(
      () => widget.receptionService.callNext(
        branchId: data.branch.id,
        counterNumber: result.counterNumber,
        serviceId: result.serviceId,
      ),
    );
  }

  Future<void> _openTransferDialog(QueueTokenItem token) async {
    final data = _data;
    if (data == null) {
      return;
    }

    final targetServices = data.services
        .where((s) => s.id != token.serviceId)
        .toList();

    if (targetServices.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('No other services available for transfer.'),
        ),
      );
      return;
    }

    final newServiceId = await showDialog<int>(
      context: context,
      builder: (_) => _TransferTokenDialog(
        token: token,
        services: targetServices,
      ),
    );

    if (newServiceId == null || !mounted) {
      return;
    }

    await _runAction(
      () => widget.receptionService.transferToken(
        tokenId: token.id,
        newServiceId: newServiceId,
      ),
    );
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
                onPressed: _loadDesk,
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
    final isTwoCol = width >= 1040;
    final theme = Theme.of(context);

    final appointmentsCard = _TodayAppointmentsCard(
      appointments: data.todayAppointments,
      searchController: _searchController,
      isBusy: _isActionBusy,
      onSearch: () => _loadDesk(),
      onClearSearch: () {
        _searchController.clear();
        _loadDesk();
      },
      onCheckIn: (apt) => _runAction(
        () => widget.receptionService.checkIn(apt.id),
      ),
    );

    final queueColumn = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _CurrentlyServingCard(
          serving: data.serving,
          servingCount: data.servingCount,
          isBusy: _isActionBusy,
          onRecall: (token) => _runAction(
            () => widget.receptionService.recallToken(token.id),
          ),
          onComplete: (token) => _runAction(
            () => widget.receptionService.completeToken(token.id),
          ),
          onSkip: (token) => _runAction(
            () => widget.receptionService.skipToken(token.id),
          ),
        ),
        const SizedBox(height: 20),
        _WaitingLobbyCard(
          waiting: data.waiting,
          waitingCount: data.waitingCount,
          isBusy: _isActionBusy,
          onTransfer: _openTransferDialog,
        ),
      ],
    );

    return RefreshIndicator(
      onRefresh: () => _loadDesk(),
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
                      constraints: const BoxConstraints(maxWidth: 520),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Reception Desk Console',
                            style: theme.textTheme.headlineSmall?.copyWith(
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            '${data.branch.name} • ${data.formattedDate}',
                            style: const TextStyle(color: Color(0xFF64748B)),
                          ),
                        ],
                      ),
                    ),
                    Wrap(
                      spacing: 10,
                      runSpacing: 10,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        if (data.canSwitchBranch && data.branches.length > 1)
                          ConstrainedBox(
                            constraints: const BoxConstraints(maxWidth: 230),
                            child: DropdownButtonFormField<int>(
                              initialValue: _selectedBranchId,
                              isExpanded: true,
                              decoration: const InputDecoration(
                                labelText: 'Branch',
                                contentPadding: EdgeInsets.symmetric(
                                  horizontal: 12,
                                  vertical: 10,
                                ),
                              ),
                              items: data.branches.map((branch) {
                                return DropdownMenuItem<int>(
                                  value: branch.id,
                                  child: Text(
                                    branch.name,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                );
                              }).toList(),
                              onChanged: (value) {
                                if (value != null &&
                                    value != _selectedBranchId) {
                                  setState(() {
                                    _selectedBranchId = value;
                                  });
                                  _loadDesk();
                                }
                              },
                            ),
                          ),
                        IconButton.outlined(
                          onPressed: _isLoading ? null : () => _loadDesk(),
                          icon: const Icon(Icons.refresh_rounded),
                          tooltip: 'Refresh desk',
                        ),
                        FilledButton.icon(
                          onPressed: _isActionBusy ? null : _openWalkInDialog,
                          style: FilledButton.styleFrom(
                            backgroundColor: const Color(0xFF16A34A),
                          ),
                          icon: const Icon(
                            Icons.confirmation_number_outlined,
                            size: 18,
                          ),
                          label: const Text('New Walk-In Token'),
                        ),
                        FilledButton.icon(
                          onPressed: _isActionBusy ? null : _openCallNextDialog,
                          icon: const Icon(Icons.campaign_rounded, size: 18),
                          label: const Text('Call Next Customer'),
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
                      Expanded(flex: 7, child: appointmentsCard),
                      const SizedBox(width: 20),
                      Expanded(flex: 5, child: queueColumn),
                    ],
                  )
                else ...[
                  queueColumn,
                  const SizedBox(height: 20),
                  appointmentsCard,
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _TodayAppointmentsCard extends StatelessWidget {
  const _TodayAppointmentsCard({
    required this.appointments,
    required this.searchController,
    required this.isBusy,
    required this.onSearch,
    required this.onClearSearch,
    required this.onCheckIn,
  });

  final List<AppointmentItem> appointments;
  final TextEditingController searchController;
  final bool isBusy;
  final VoidCallback onSearch;
  final VoidCallback onClearSearch;
  final ValueChanged<AppointmentItem> onCheckIn;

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
                  Icons.event_note_rounded,
                  color: theme.colorScheme.primary,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    "Today's Booked Appointments",
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                Chip(
                  label: Text('${appointments.length} Total'),
                  visualDensity: VisualDensity.compact,
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Wrap(
              spacing: 8,
              runSpacing: 8,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 420),
                  child: ValueListenableBuilder<TextEditingValue>(
                    valueListenable: searchController,
                    builder: (context, value, _) {
                      return TextField(
                        controller: searchController,
                        textInputAction: TextInputAction.search,
                        onSubmitted: (_) => onSearch(),
                        decoration: InputDecoration(
                          hintText:
                              'Search phone, patient name, or reference...',
                          prefixIcon: const Icon(Icons.search_rounded),
                          suffixIcon: value.text.isNotEmpty
                              ? IconButton(
                                  onPressed: onClearSearch,
                                  icon: const Icon(Icons.clear_rounded),
                                )
                              : null,
                        ),
                      );
                    },
                  ),
                ),
                OutlinedButton(
                  onPressed: onSearch,
                  child: const Text('Search'),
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
                  'No appointments matching your criteria for today.',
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
                    runSpacing: 10,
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
                              '${apt.serviceName} • ${apt.providerName ?? 'Any Specialist'}',
                              style: const TextStyle(
                                fontSize: 13,
                                color: Color(0xFF475569),
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              '${apt.customerPhone ?? ''} • Ref: ${apt.referenceCode}',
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
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          _SmallPill(
                            label: apt.status.replaceAll('_', ' ').toUpperCase(),
                            bg: const Color(0xFFE0F2FE),
                            fg: const Color(0xFF0369A1),
                          ),
                          if (apt.queueTokenNumber != null)
                            _SmallPill(
                              label: apt.queueTokenNumber!,
                              bg: const Color(0xFF0F172A),
                              fg: Colors.white,
                            ),
                          if (apt.canBeCheckedIn)
                            FilledButton.icon(
                              onPressed: isBusy ? null : () => onCheckIn(apt),
                              style: FilledButton.styleFrom(
                                backgroundColor: const Color(0xFF16A34A),
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 14,
                                  vertical: 10,
                                ),
                              ),
                              icon: const Icon(Icons.login_rounded, size: 16),
                              label: const Text('Check-In'),
                            )
                          else if (apt.queueTokenNumber != null)
                            const _SmallPill(
                              label: 'CHECKED IN',
                              bg: Color(0xFFDCFCE7),
                              fg: Color(0xFF15803D),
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

class _CurrentlyServingCard extends StatelessWidget {
  const _CurrentlyServingCard({
    required this.serving,
    required this.servingCount,
    required this.isBusy,
    required this.onRecall,
    required this.onComplete,
    required this.onSkip,
  });

  final List<QueueTokenItem> serving;
  final int servingCount;
  final bool isBusy;
  final ValueChanged<QueueTokenItem> onRecall;
  final ValueChanged<QueueTokenItem> onComplete;
  final ValueChanged<QueueTokenItem> onSkip;

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            color: const Color(0xFF16A34A),
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
            child: Row(
              children: [
                const Icon(Icons.notifications_active_rounded, color: Colors.white),
                const SizedBox(width: 10),
                const Expanded(
                  child: Text(
                    'Currently Serving at Counters',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                      fontSize: 16,
                    ),
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 4,
                  ),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    '$servingCount Active',
                    style: const TextStyle(
                      color: Color(0xFF15803D),
                      fontWeight: FontWeight.w800,
                      fontSize: 12,
                    ),
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(16),
            child: serving.isEmpty
                ? const Padding(
                    padding: EdgeInsets.symmetric(vertical: 20),
                    child: Center(
                      child: Text(
                        'No tokens currently being served. Click "Call Next Customer" to summon waiting patients.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: Color(0xFF64748B)),
                      ),
                    ),
                  )
                : Column(
                    children: serving.map((token) {
                      return Container(
                        margin: const EdgeInsets.only(bottom: 12),
                        padding: const EdgeInsets.all(16),
                        decoration: BoxDecoration(
                          color: const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: const Color(0xFFE2E8F0)),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Wrap(
                              alignment: WrapAlignment.spaceBetween,
                              spacing: 12,
                              runSpacing: 8,
                              children: [
                                Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    _SmallPill(
                                      label: token.counterNumber ?? 'Counter',
                                      bg: const Color(0xFFE0F2FE),
                                      fg: const Color(0xFF0369A1),
                                    ),
                                    const SizedBox(height: 6),
                                    Text(
                                      token.tokenNumber,
                                      style: const TextStyle(
                                        fontSize: 28,
                                        fontWeight: FontWeight.w900,
                                        color: Color(0xFF15803D),
                                      ),
                                    ),
                                    Text(
                                      token.customerName ?? 'Walk-in Guest',
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w700,
                                      ),
                                    ),
                                    if (token.serviceName != null)
                                      Text(
                                        token.serviceName!,
                                        style: const TextStyle(
                                          fontSize: 12,
                                          color: Color(0xFF64748B),
                                        ),
                                      ),
                                  ],
                                ),
                                Column(
                                  crossAxisAlignment: CrossAxisAlignment.end,
                                  children: [
                                    if (token.calledTime != null)
                                      Text(
                                        'Called: ${token.calledTime}',
                                        style: const TextStyle(
                                          fontSize: 12,
                                          color: Color(0xFF64748B),
                                        ),
                                      ),
                                    if (token.recallCount > 0) ...[
                                      const SizedBox(height: 4),
                                      _SmallPill(
                                        label: 'Recall #${token.recallCount}',
                                        bg: const Color(0xFFFEF3C7),
                                        fg: const Color(0xFFB45309),
                                      ),
                                    ],
                                  ],
                                ),
                              ],
                            ),
                            const Divider(height: 20),
                            Wrap(
                              spacing: 8,
                              runSpacing: 8,
                              children: [
                                OutlinedButton.icon(
                                  onPressed: isBusy
                                      ? null
                                      : () => onRecall(token),
                                  icon: const Icon(
                                    Icons.volume_up_rounded,
                                    size: 16,
                                  ),
                                  label: const Text('Recall'),
                                ),
                                FilledButton.icon(
                                  onPressed: isBusy
                                      ? null
                                      : () => onComplete(token),
                                  style: FilledButton.styleFrom(
                                    backgroundColor: const Color(0xFF16A34A),
                                  ),
                                  icon: const Icon(
                                    Icons.check_circle_outline_rounded,
                                    size: 16,
                                  ),
                                  label: const Text('Complete'),
                                ),
                                OutlinedButton.icon(
                                  onPressed: isBusy
                                      ? null
                                      : () => onSkip(token),
                                  style: OutlinedButton.styleFrom(
                                    foregroundColor: const Color(0xFFDC2626),
                                    side: const BorderSide(
                                      color: Color(0xFFFECACA),
                                    ),
                                  ),
                                  icon: const Icon(
                                    Icons.skip_next_rounded,
                                    size: 16,
                                  ),
                                  label: const Text('Skip'),
                                ),
                              ],
                            ),
                          ],
                        ),
                      );
                    }).toList(),
                  ),
          ),
        ],
      ),
    );
  }
}

class _WaitingLobbyCard extends StatelessWidget {
  const _WaitingLobbyCard({
    required this.waiting,
    required this.waitingCount,
    required this.isBusy,
    required this.onTransfer,
  });

  final List<QueueTokenItem> waiting;
  final int waitingCount;
  final bool isBusy;
  final ValueChanged<QueueTokenItem> onTransfer;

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
                    'Waiting Queue (Lobby)',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                _SmallPill(
                  label: '$waitingCount Waiting',
                  bg: const Color(0xFFFEF3C7),
                  fg: const Color(0xFFB45309),
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          if (waiting.isEmpty)
            const Padding(
              padding: EdgeInsets.all(24),
              child: Center(
                child: Text(
                  'Queue is empty. No customers waiting.',
                  style: TextStyle(color: Color(0xFF64748B)),
                ),
              ),
            )
          else
            ListView.separated(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: waiting.length,
              separatorBuilder: (_, _) => const Divider(height: 1),
              itemBuilder: (context, index) {
                final token = waiting[index];
                return Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 16,
                    vertical: 12,
                  ),
                  child: Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 10,
                    runSpacing: 8,
                    children: [
                      ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 300),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Wrap(
                              spacing: 8,
                              runSpacing: 4,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                _SmallPill(
                                  label: token.tokenNumber,
                                  bg: const Color(0xFF0F172A),
                                  fg: Colors.white,
                                ),
                                Text(
                                  token.customerName ?? 'Guest',
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                                _SmallPill(
                                  label: token.priorityLabel.toUpperCase(),
                                  bg: token.priority == 1
                                      ? const Color(0xFFE0F2FE)
                                      : const Color(0xFFF1F5F9),
                                  fg: token.priority == 1
                                      ? const Color(0xFF0369A1)
                                      : const Color(0xFF475569),
                                ),
                              ],
                            ),
                            const SizedBox(height: 4),
                            Text(
                              '${token.serviceName ?? ''} • Waiting ${token.waitMinutesElapsed}m',
                              style: const TextStyle(
                                fontSize: 12,
                                color: Color(0xFF64748B),
                              ),
                            ),
                          ],
                        ),
                      ),
                      OutlinedButton.icon(
                        onPressed: isBusy ? null : () => onTransfer(token),
                        icon: const Icon(Icons.swap_horiz_rounded, size: 16),
                        label: const Text('Transfer'),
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

class _SmallPill extends StatelessWidget {
  const _SmallPill({
    required this.label,
    required this.bg,
    required this.fg,
  });

  final String label;
  final Color bg;
  final Color fg;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: fg,
          fontSize: 11,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }
}

class _WalkInResult {
  const _WalkInResult({
    required this.serviceId,
    required this.customerName,
    this.customerPhone,
    this.providerId,
  });

  final int serviceId;
  final String customerName;
  final String? customerPhone;
  final int? providerId;
}

class _WalkInDialog extends StatefulWidget {
  const _WalkInDialog({
    required this.services,
    required this.providers,
  });

  final List<ServiceOption> services;
  final List<ProviderOption> providers;

  @override
  State<_WalkInDialog> createState() => _WalkInDialogState();
}

class _WalkInDialogState extends State<_WalkInDialog> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _phoneController = TextEditingController();
  int? _serviceId;
  int? _providerId;

  @override
  void initState() {
    super.initState();
    if (widget.services.isNotEmpty) {
      _serviceId = widget.services.first.id;
    }
  }

  @override
  void dispose() {
    _nameController.dispose();
    _phoneController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Issue Walk-In Token'),
      content: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 440),
        child: SingleChildScrollView(
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextFormField(
                  controller: _nameController,
                  autofocus: true,
                  decoration: const InputDecoration(
                    labelText: 'Customer / Patient Name',
                    hintText: 'e.g. Michael Scott',
                  ),
                  validator: (v) => (v == null || v.trim().isEmpty)
                      ? 'Customer name is required.'
                      : null,
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _phoneController,
                  decoration: const InputDecoration(
                    labelText: 'Phone Number (Optional)',
                    hintText: '+880 1711 000000',
                  ),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<int>(
                  initialValue: _serviceId,
                  isExpanded: true,
                  decoration: const InputDecoration(
                    labelText: 'Requested Service',
                  ),
                  items: widget.services.map((s) {
                    return DropdownMenuItem<int>(
                      value: s.id,
                      child: Text(
                        '${s.name} — ৳${s.price.toStringAsFixed(0)}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    );
                  }).toList(),
                  onChanged: (v) => setState(() => _serviceId = v),
                  validator: (v) => v == null ? 'Select a service.' : null,
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<int?>(
                  initialValue: _providerId,
                  isExpanded: true,
                  decoration: const InputDecoration(
                    labelText: 'Preferred Doctor (Optional)',
                  ),
                  items: [
                    const DropdownMenuItem<int?>(
                      value: null,
                      child: Text(
                        'Any Available Specialist',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                    ...widget.providers.map((p) {
                      return DropdownMenuItem<int?>(
                        value: p.id,
                        child: Text(
                          p.name,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      );
                    }),
                  ],
                  onChanged: (v) => setState(() => _providerId = v),
                ),
              ],
            ),
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Cancel'),
        ),
        FilledButton(
          style: FilledButton.styleFrom(
            backgroundColor: const Color(0xFF16A34A),
          ),
          onPressed: () {
            if (_formKey.currentState!.validate() && _serviceId != null) {
              Navigator.of(context).pop(
                _WalkInResult(
                  serviceId: _serviceId!,
                  customerName: _nameController.text.trim(),
                  customerPhone: _phoneController.text.trim(),
                  providerId: _providerId,
                ),
              );
            }
          },
          child: const Text('Generate Token'),
        ),
      ],
    );
  }
}

class _CallNextResult {
  const _CallNextResult({
    required this.counterNumber,
    this.serviceId,
  });

  final String counterNumber;
  final int? serviceId;
}

class _CallNextDialog extends StatefulWidget {
  const _CallNextDialog({
    required this.counters,
    required this.services,
  });

  final List<String> counters;
  final List<ServiceOption> services;

  @override
  State<_CallNextDialog> createState() => _CallNextDialogState();
}

class _CallNextDialogState extends State<_CallNextDialog> {
  late String _counterNumber;
  int? _serviceId;

  @override
  void initState() {
    super.initState();
    _counterNumber = widget.counters.isNotEmpty
        ? widget.counters.first
        : 'Counter 1';
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Call Next Customer'),
      content: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 440),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            DropdownButtonFormField<String>(
              initialValue: _counterNumber,
              isExpanded: true,
              decoration: const InputDecoration(
                labelText: 'Assigned Counter / Room',
              ),
              items: widget.counters.map((counter) {
                return DropdownMenuItem<String>(
                  value: counter,
                  child: Text(
                    counter,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                );
              }).toList(),
              onChanged: (v) {
                if (v != null) {
                  setState(() => _counterNumber = v);
                }
              },
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<int?>(
              initialValue: _serviceId,
              isExpanded: true,
              decoration: const InputDecoration(
                labelText: 'Filter Service Queue (Optional)',
              ),
              items: [
                const DropdownMenuItem<int?>(
                  value: null,
                  child: Text(
                    'All Waiting Services (By Priority)',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                ...widget.services.map((s) {
                  return DropdownMenuItem<int?>(
                    value: s.id,
                    child: Text(
                      s.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  );
                }),
              ],
              onChanged: (v) => setState(() => _serviceId = v),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: () {
            Navigator.of(context).pop(
              _CallNextResult(
                counterNumber: _counterNumber,
                serviceId: _serviceId,
              ),
            );
          },
          child: const Text('Call Customer Now'),
        ),
      ],
    );
  }
}

class _TransferTokenDialog extends StatefulWidget {
  const _TransferTokenDialog({
    required this.token,
    required this.services,
  });

  final QueueTokenItem token;
  final List<ServiceOption> services;

  @override
  State<_TransferTokenDialog> createState() => _TransferTokenDialogState();
}

class _TransferTokenDialogState extends State<_TransferTokenDialog> {
  late int _newServiceId;

  @override
  void initState() {
    super.initState();
    _newServiceId = widget.services.first.id;
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('Transfer Token [${widget.token.tokenNumber}]'),
      content: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 420),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Transfer ${widget.token.customerName ?? 'this patient'} to another service queue:',
            ),
            const SizedBox(height: 14),
            DropdownButtonFormField<int>(
              initialValue: _newServiceId,
              isExpanded: true,
              decoration: const InputDecoration(
                labelText: 'Destination Service',
              ),
              items: widget.services.map((s) {
                return DropdownMenuItem<int>(
                  value: s.id,
                  child: Text(
                    '${s.name} (${s.durationMinutes}m)',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                );
              }).toList(),
              onChanged: (v) {
                if (v != null) {
                  setState(() => _newServiceId = v);
                }
              },
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: () => Navigator.of(context).pop(_newServiceId),
          child: const Text('Transfer Queue'),
        ),
      ],
    );
  }
}
