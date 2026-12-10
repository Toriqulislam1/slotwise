import 'dart:async';

import 'package:flutter/material.dart';

import '../../models/queue_models.dart';
import '../../services/api_client.dart';
import '../../services/display_service.dart';

class DisplayBoardScreen extends StatefulWidget {
  const DisplayBoardScreen({
    super.key,
    required this.displayService,
    this.initialBranchId,
    this.pollInterval = const Duration(seconds: 5),
    this.onClose,
  });

  final DisplayService displayService;
  final int? initialBranchId;
  final Duration? pollInterval;
  final VoidCallback? onClose;

  @override
  State<DisplayBoardScreen> createState() => _DisplayBoardScreenState();
}

class _DisplayBoardScreenState extends State<DisplayBoardScreen> {
  List<BranchOption> _branches = const [];
  int? _selectedBranchId;
  DisplaySnapshot? _snapshot;
  bool _isLoading = true;
  String? _errorMessage;
  Timer? _pollTimer;
  Timer? _clockTimer;
  DateTime _now = DateTime.now();

  @override
  void initState() {
    super.initState();
    _loadInitial();

    if (widget.pollInterval != null) {
      _pollTimer = Timer.periodic(widget.pollInterval!, (_) {
        if (_selectedBranchId != null) {
          _fetchSnapshot(_selectedBranchId!, silent: true);
        }
      });
      _clockTimer = Timer.periodic(const Duration(seconds: 1), (_) {
        if (mounted) {
          setState(() {
            _now = DateTime.now();
          });
        }
      });
    }
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _clockTimer?.cancel();
    super.dispose();
  }

  Future<void> _loadInitial() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final branches = await widget.displayService.fetchBranches();
      if (!mounted) {
        return;
      }

      if (branches.isEmpty) {
        setState(() {
          _branches = const [];
          _isLoading = false;
          _errorMessage = 'No active branches available.';
        });
        return;
      }

      final preferredId = widget.initialBranchId;
      final selectedId = branches.any((b) => b.id == preferredId)
          ? preferredId!
          : branches.first.id;

      setState(() {
        _branches = branches;
        _selectedBranchId = selectedId;
      });

      await _fetchSnapshot(selectedId);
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
        _errorMessage = 'Failed to load live display board.';
        _isLoading = false;
      });
    }
  }

  Future<void> _fetchSnapshot(int branchId, {bool silent = false}) async {
    if (!silent) {
      setState(() {
        _isLoading = true;
        _errorMessage = null;
      });
    }

    try {
      final snapshot = await widget.displayService.fetchDisplaySnapshot(
        branchId,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _snapshot = snapshot;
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
        _errorMessage = 'Unable to refresh live queue data.';
        _isLoading = false;
      });
    }
  }

  String _formatLocalClock(DateTime dt) {
    final hour12 = dt.hour % 12 == 0 ? 12 : dt.hour % 12;
    final h = hour12.toString().padLeft(2, '0');
    final m = dt.minute.toString().padLeft(2, '0');
    final s = dt.second.toString().padLeft(2, '0');
    final period = dt.hour >= 12 ? 'PM' : 'AM';
    return '$h:$m:$s $period';
  }

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    final isWide = width >= 960;
    final isMobile = width < 600;

    return Scaffold(
      backgroundColor: const Color(0xFFF8FAFC),
      body: Column(
        children: [
          _buildTopBar(context, isWide: isWide, isMobile: isMobile),
          Expanded(
            child: _isLoading && _snapshot == null
                ? const Center(child: CircularProgressIndicator())
                : _errorMessage != null && _snapshot == null
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Container(
                            padding: const EdgeInsets.all(16),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              shape: BoxShape.circle,
                              border: Border.all(
                                color: const Color(0xFFE2E8F0),
                              ),
                            ),
                            child: const Icon(
                              Icons.tv_off_rounded,
                              size: 36,
                              color: Color(0xFF94A3B8),
                            ),
                          ),
                          const SizedBox(height: 14),
                          Text(
                            _errorMessage!,
                            textAlign: TextAlign.center,
                            style: const TextStyle(
                              color: Color(0xFF475569),
                              fontSize: 15,
                            ),
                          ),
                          const SizedBox(height: 16),
                          FilledButton.icon(
                            onPressed: _loadInitial,
                            icon: const Icon(Icons.refresh_rounded, size: 18),
                            label: const Text('Retry'),
                          ),
                        ],
                      ),
                    ),
                  )
                : _buildBoardBody(isWide: isWide, isMobile: isMobile),
          ),
          _buildFooter(),
        ],
      ),
    );
  }

  Widget _buildTopBar(
    BuildContext context, {
    required bool isWide,
    required bool isMobile,
  }) {
    final canGoBack = widget.onClose != null || Navigator.of(context).canPop();

    return Container(
      width: double.infinity,
      padding: EdgeInsets.symmetric(
        horizontal: isMobile ? 16 : 28,
        vertical: 14,
      ),
      decoration: const BoxDecoration(
        color: Colors.white,
        border: Border(
          bottom: BorderSide(color: Color(0xFFE2E8F0)),
        ),
      ),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 1360),
          child: Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: 16,
            runSpacing: 12,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (canGoBack) ...[
                    IconButton(
                      onPressed:
                          widget.onClose ?? () => Navigator.of(context).pop(),
                      icon: const Icon(Icons.arrow_back_rounded),
                      style: IconButton.styleFrom(
                        backgroundColor: const Color(0xFFF1F5F9),
                        foregroundColor: const Color(0xFF334155),
                      ),
                      tooltip: 'Back',
                    ),
                    const SizedBox(width: 12),
                  ],
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: const Color(0xFFF0F9FF),
                      borderRadius: BorderRadius.circular(11),
                      border: Border.all(color: const Color(0xFFBAE6FD)),
                    ),
                    child: const Icon(
                      Icons.event_available_rounded,
                      color: Color(0xFF0284C7),
                      size: 22,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Flexible(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Flexible(
                              child: Text(
                                _snapshot?.branch.name ?? 'SlotWise',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 18,
                                  fontWeight: FontWeight.w800,
                                  color: Color(0xFF0F172A),
                                  letterSpacing: -0.3,
                                ),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 8,
                                vertical: 3,
                              ),
                              decoration: BoxDecoration(
                                color: const Color(0xFFECFDF5),
                                borderRadius: BorderRadius.circular(20),
                                border: Border.all(
                                  color: const Color(0xFFA7F3D0),
                                ),
                              ),
                              child: const Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(
                                    Icons.circle,
                                    size: 7,
                                    color: Color(0xFF10B981),
                                  ),
                                  SizedBox(width: 5),
                                  Text(
                                    'LIVE',
                                    style: TextStyle(
                                      fontSize: 10,
                                      fontWeight: FontWeight.w800,
                                      letterSpacing: 0.8,
                                      color: Color(0xFF047857),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 1),
                        Text(
                          _snapshot?.formattedDate.isNotEmpty == true
                              ? _snapshot!.formattedDate
                              : 'Public Live Queue Monitor',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 12,
                            color: Color(0xFF64748B),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              Wrap(
                spacing: 10,
                runSpacing: 10,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  if (_branches.isNotEmpty)
                    ConstrainedBox(
                      constraints: BoxConstraints(
                        maxWidth: isMobile ? 220 : 260,
                      ),
                      child: Container(
                        height: 40,
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        decoration: BoxDecoration(
                          color: const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: const Color(0xFFE2E8F0)),
                        ),
                        child: DropdownButtonHideUnderline(
                          child: DropdownButton<int>(
                            value: _selectedBranchId,
                            isExpanded: true,
                            icon: const Icon(
                              Icons.keyboard_arrow_down_rounded,
                              color: Color(0xFF64748B),
                            ),
                            style: const TextStyle(
                              color: Color(0xFF0F172A),
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                            ),
                            items: _branches.map((branch) {
                              return DropdownMenuItem<int>(
                                value: branch.id,
                                child: Text(
                                  '${branch.name} (${branch.code})',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                ),
                              );
                            }).toList(),
                            onChanged: (value) {
                              if (value != null && value != _selectedBranchId) {
                                setState(() {
                                  _selectedBranchId = value;
                                });
                                _fetchSnapshot(value);
                              }
                            },
                          ),
                        ),
                      ),
                    ),
                  IconButton.outlined(
                    onPressed: _selectedBranchId == null
                        ? null
                        : () => _fetchSnapshot(_selectedBranchId!),
                    icon: const Icon(Icons.refresh_rounded, size: 18),
                    tooltip: 'Refresh queue now',
                  ),
                  if (isWide)
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 14,
                        vertical: 8,
                      ),
                      decoration: BoxDecoration(
                        color: const Color(0xFFF8FAFC),
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(
                            Icons.schedule_rounded,
                            size: 16,
                            color: Color(0xFF0284C7),
                          ),
                          const SizedBox(width: 8),
                          Text(
                            _formatLocalClock(_now),
                            style: const TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.w700,
                              color: Color(0xFF0F172A),
                              fontFeatures: [FontFeature.tabularFigures()],
                            ),
                          ),
                        ],
                      ),
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildBoardBody({required bool isWide, required bool isMobile}) {
    final snapshot = _snapshot!;

    final servingPanel = _NowServingStage(
      serving: snapshot.serving,
      isMobile: isMobile,
    );
    final waitingPanel = _NextUpQueueCard(
      waiting: snapshot.waiting,
      waitingCount: snapshot.waitingCount,
    );

    return SingleChildScrollView(
      padding: EdgeInsets.all(isMobile ? 16 : 28),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 1360),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              LayoutBuilder(
                builder: (context, constraints) {
                  final cols = constraints.maxWidth >= 880
                      ? 4
                      : constraints.maxWidth >= 480
                      ? 2
                      : 1;
                  final cardWidth =
                      (constraints.maxWidth - (14 * (cols - 1))) / cols;

                  return Wrap(
                    spacing: 14,
                    runSpacing: 14,
                    children: [
                      SizedBox(
                        width: cardWidth,
                        child: _CleanStatTile(
                          label: 'Now Serving',
                          value: '${snapshot.servingCount}',
                          icon: Icons.campaign_rounded,
                          accent: const Color(0xFF059669),
                          tint: const Color(0xFFECFDF5),
                        ),
                      ),
                      SizedBox(
                        width: cardWidth,
                        child: _CleanStatTile(
                          label: 'Waiting in Lobby',
                          value: '${snapshot.waitingCount}',
                          icon: Icons.groups_rounded,
                          accent: const Color(0xFFD97706),
                          tint: const Color(0xFFFFFBEB),
                        ),
                      ),
                      SizedBox(
                        width: cardWidth,
                        child: _CleanStatTile(
                          label: 'Completed Today',
                          value: '${snapshot.completedCount}',
                          icon: Icons.check_circle_outline_rounded,
                          accent: const Color(0xFF0284C7),
                          tint: const Color(0xFFF0F9FF),
                        ),
                      ),
                      SizedBox(
                        width: cardWidth,
                        child: _CleanStatTile(
                          label: 'Avg. Wait Time',
                          value: '${snapshot.averageWaitTimeMinutes}m',
                          icon: Icons.timer_outlined,
                          accent: const Color(0xFF475569),
                          tint: const Color(0xFFF1F5F9),
                        ),
                      ),
                    ],
                  );
                },
              ),
              const SizedBox(height: 22),
              if (isWide)
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(flex: 7, child: servingPanel),
                    const SizedBox(width: 24),
                    Expanded(flex: 5, child: waitingPanel),
                  ],
                )
              else ...[
                servingPanel,
                const SizedBox(height: 20),
                waitingPanel,
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildFooter() {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 12),
      decoration: const BoxDecoration(
        color: Colors.white,
        border: Border(
          top: BorderSide(color: Color(0xFFE2E8F0)),
        ),
      ),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 1360),
          child: const Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: 16,
            runSpacing: 6,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    Icons.info_outline_rounded,
                    size: 16,
                    color: Color(0xFF0284C7),
                  ),
                  SizedBox(width: 8),
                  Flexible(
                    child: Text(
                      'Please proceed to your assigned counter or room when your token appears.',
                      style: TextStyle(
                        color: Color(0xFF475569),
                        fontSize: 13,
                      ),
                    ),
                  ),
                ],
              ),
              Text(
                'Auto-syncs every 5 seconds',
                style: TextStyle(
                  color: Color(0xFF94A3B8),
                  fontSize: 12,
                  fontWeight: FontWeight.w500,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _CleanStatTile extends StatelessWidget {
  const _CleanStatTile({
    required this.label,
    required this.value,
    required this.icon,
    required this.accent,
    required this.tint,
  });

  final String label;
  final String value;
  final IconData icon;
  final Color accent;
  final Color tint;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Row(
        children: [
          Container(
            width: 42,
            height: 42,
            decoration: BoxDecoration(
              color: tint,
              borderRadius: BorderRadius.circular(11),
            ),
            child: Icon(icon, color: accent, size: 21),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: Color(0xFF64748B),
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  value,
                  style: const TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.w800,
                    color: Color(0xFF0F172A),
                    fontFeatures: [FontFeature.tabularFigures()],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _NowServingStage extends StatelessWidget {
  const _NowServingStage({
    required this.serving,
    required this.isMobile,
  });

  final List<QueueTokenItem> serving;
  final bool isMobile;

  @override
  Widget build(BuildContext context) {
    final top = serving.isNotEmpty ? serving.first : null;
    final others = serving.length > 1
        ? serving.sublist(1)
        : const <QueueTokenItem>[];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Container(
          padding: EdgeInsets.symmetric(
            horizontal: isMobile ? 24 : 40,
            vertical: isMobile ? 36 : 52,
          ),
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
              colors: [Color(0xFF0F172A), Color(0xFF1E293B)],
            ),
            borderRadius: BorderRadius.circular(20),
            boxShadow: [
              BoxShadow(
                color: const Color(0xFF0F172A).withValues(alpha: 0.14),
                blurRadius: 24,
                offset: const Offset(0, 10),
              ),
            ],
          ),
          child: Column(
            children: [
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 6,
                ),
                decoration: BoxDecoration(
                  color: top != null
                      ? const Color(0xFF10B981).withValues(alpha: 0.16)
                      : Colors.white.withValues(alpha: 0.08),
                  borderRadius: BorderRadius.circular(24),
                  border: Border.all(
                    color: top != null
                        ? const Color(0xFF34D399).withValues(alpha: 0.45)
                        : Colors.white.withValues(alpha: 0.14),
                  ),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      Icons.circle,
                      size: 8,
                      color: top != null
                          ? const Color(0xFF34D399)
                          : const Color(0xFF94A3B8),
                    ),
                    const SizedBox(width: 8),
                    const Text(
                      'NOW SERVING',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 2.2,
                        color: Colors.white,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 28),
              FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  top?.tokenNumber ?? '— —',
                  style: TextStyle(
                    fontSize: isMobile ? 76 : 112,
                    fontWeight: FontWeight.w900,
                    letterSpacing: 2,
                    color: top != null
                        ? Colors.white
                        : const Color(0xFF475569),
                    height: 1.0,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
              ),
              const SizedBox(height: 24),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 22,
                  vertical: 12,
                ),
                decoration: BoxDecoration(
                  color: top != null
                      ? const Color(0xFF0284C7)
                      : Colors.white.withValues(alpha: 0.07),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      top != null
                          ? Icons.meeting_room_rounded
                          : Icons.hourglass_empty_rounded,
                      size: 20,
                      color: top != null
                          ? Colors.white
                          : const Color(0xFF94A3B8),
                    ),
                    const SizedBox(width: 10),
                    Flexible(
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(
                          top?.counterNumber ?? 'Standby — Please Wait',
                          style: TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.w700,
                            color: top != null
                                ? Colors.white
                                : const Color(0xFFCBD5E1),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 18),
              Text(
                top?.serviceName ?? 'Next token will appear here automatically',
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w500,
                  color: Color(0xFF94A3B8),
                ),
              ),
            ],
          ),
        ),
        if (others.isNotEmpty) ...[
          const SizedBox(height: 16),
          const Text(
            'ACTIVE AT OTHER COUNTERS',
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w800,
              letterSpacing: 1.2,
              color: Color(0xFF64748B),
            ),
          ),
          const SizedBox(height: 10),
          LayoutBuilder(
            builder: (context, constraints) {
              final cols = constraints.maxWidth >= 520 ? 2 : 1;
              final itemWidth =
                  (constraints.maxWidth - (12 * (cols - 1))) / cols;

              return Wrap(
                spacing: 12,
                runSpacing: 12,
                children: others.map((token) {
                  return SizedBox(
                    width: itemWidth,
                    child: Container(
                      padding: const EdgeInsets.all(16),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: const Color(0xFFE2E8F0)),
                      ),
                      child: Row(
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 12,
                              vertical: 8,
                            ),
                            decoration: BoxDecoration(
                              color: const Color(0xFF0F172A),
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Text(
                              token.tokenNumber,
                              style: const TextStyle(
                                fontSize: 18,
                                fontWeight: FontWeight.w800,
                                color: Colors.white,
                                fontFeatures: [FontFeature.tabularFigures()],
                              ),
                            ),
                          ),
                          const SizedBox(width: 14),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  token.counterNumber ?? 'Counter',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                    color: Color(0xFF0284C7),
                                    fontSize: 14,
                                  ),
                                ),
                                if (token.serviceName != null)
                                  Text(
                                    token.serviceName!,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontSize: 12,
                                      color: Color(0xFF64748B),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                }).toList(),
              );
            },
          ),
        ],
      ],
    );
  }
}

class _NextUpQueueCard extends StatelessWidget {
  const _NextUpQueueCard({
    required this.waiting,
    required this.waitingCount,
  });

  final List<QueueTokenItem> waiting;
  final int waitingCount;

  @override
  Widget build(BuildContext context) {
    final visibleWaiting = waiting.take(8).toList();

    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(22, 20, 22, 16),
            child: Row(
              children: [
                const Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Next Up',
                        style: TextStyle(
                          fontSize: 18,
                          fontWeight: FontWeight.w800,
                          color: Color(0xFF0F172A),
                        ),
                      ),
                      SizedBox(height: 2),
                      Text(
                        'Upcoming tokens in priority order',
                        style: TextStyle(
                          fontSize: 12,
                          color: Color(0xFF64748B),
                        ),
                      ),
                    ],
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 6,
                  ),
                  decoration: BoxDecoration(
                    color: waitingCount > 0
                        ? const Color(0xFFFFFBEB)
                        : const Color(0xFFF1F5F9),
                    borderRadius: BorderRadius.circular(20),
                    border: Border.all(
                      color: waitingCount > 0
                          ? const Color(0xFFFDE68A)
                          : const Color(0xFFE2E8F0),
                    ),
                  ),
                  child: Text(
                    '$waitingCount Waiting',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: waitingCount > 0
                          ? const Color(0xFFB45309)
                          : const Color(0xFF64748B),
                    ),
                  ),
                ),
              ],
            ),
          ),
          const Divider(height: 1, color: Color(0xFFE2E8F0)),
          if (visibleWaiting.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: 24, vertical: 56),
              child: Column(
                children: [
                  CircleAvatar(
                    radius: 26,
                    backgroundColor: Color(0xFFF1F5F9),
                    foregroundColor: Color(0xFF94A3B8),
                    child: Icon(Icons.done_all_rounded, size: 26),
                  ),
                  SizedBox(height: 14),
                  Text(
                    'Queue is currently clear',
                    style: TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w700,
                      color: Color(0xFF334155),
                    ),
                  ),
                  SizedBox(height: 4),
                  Text(
                    'New walk-in and checked-in tokens will appear here.',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 13,
                      color: Color(0xFF94A3B8),
                    ),
                  ),
                ],
              ),
            )
          else
            ListView.separated(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              padding: const EdgeInsets.symmetric(vertical: 8),
              itemCount: visibleWaiting.length,
              separatorBuilder: (_, _) =>
                  const Divider(height: 1, indent: 22, endIndent: 22),
              itemBuilder: (context, index) {
                final token = visibleWaiting[index];
                final isBooked = token.priority == 1;

                return Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 22,
                    vertical: 13,
                  ),
                  child: Row(
                    children: [
                      Container(
                        width: 28,
                        height: 28,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          color: index == 0
                              ? const Color(0xFFF0F9FF)
                              : const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(8),
                          border: Border.all(
                            color: index == 0
                                ? const Color(0xFFBAE6FD)
                                : const Color(0xFFE2E8F0),
                          ),
                        ),
                        child: Text(
                          '${index + 1}',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w800,
                            color: index == 0
                                ? const Color(0xFF0284C7)
                                : const Color(0xFF64748B),
                          ),
                        ),
                      ),
                      const SizedBox(width: 14),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              token.tokenNumber,
                              style: const TextStyle(
                                fontSize: 20,
                                fontWeight: FontWeight.w800,
                                color: Color(0xFF0F172A),
                                fontFeatures: [FontFeature.tabularFigures()],
                              ),
                            ),
                            if (token.serviceName != null)
                              Text(
                                token.serviceName!,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: Color(0xFF64748B),
                                ),
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(width: 10),
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 9,
                              vertical: 3,
                            ),
                            decoration: BoxDecoration(
                              color: isBooked
                                  ? const Color(0xFFE0F2FE)
                                  : const Color(0xFFF1F5F9),
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Text(
                              token.priorityLabel.toUpperCase(),
                              style: TextStyle(
                                fontSize: 10,
                                fontWeight: FontWeight.w800,
                                letterSpacing: 0.4,
                                color: isBooked
                                    ? const Color(0xFF0369A1)
                                    : const Color(0xFF475569),
                              ),
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            '${token.waitMinutesElapsed}m wait',
                            style: const TextStyle(
                              fontSize: 11,
                              color: Color(0xFF94A3B8),
                              fontWeight: FontWeight.w500,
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
