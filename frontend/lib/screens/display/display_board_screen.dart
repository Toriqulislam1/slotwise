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
    final isWide = MediaQuery.sizeOf(context).width >= 920;

    return Theme(
      data: ThemeData.dark(useMaterial3: true).copyWith(
        scaffoldBackgroundColor: const Color(0xFF0B1329),
        colorScheme: const ColorScheme.dark(
          primary: Color(0xFF38BDF8),
          secondary: Color(0xFF22C55E),
          surface: Color(0xFF111E42),
        ),
      ),
      child: Scaffold(
        body: Column(
          children: [
            _buildHeader(context, isWide),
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
                            const Icon(
                              Icons.tv_off_rounded,
                              size: 48,
                              color: Colors.white54,
                            ),
                            const SizedBox(height: 12),
                            Text(
                              _errorMessage!,
                              textAlign: TextAlign.center,
                              style: const TextStyle(color: Colors.white70),
                            ),
                            const SizedBox(height: 16),
                            FilledButton.icon(
                              onPressed: _loadInitial,
                              icon: const Icon(Icons.refresh_rounded),
                              label: const Text('Retry'),
                            ),
                          ],
                        ),
                      ),
                    )
                  : _buildBoardBody(isWide),
            ),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
              decoration: const BoxDecoration(
                color: Color(0xFF090E1F),
                border: Border(
                  top: BorderSide(color: Color(0xFF1E293B)),
                ),
              ),
              child: const Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Icon(
                    Icons.info_outline_rounded,
                    size: 18,
                    color: Color(0xFF38BDF8),
                  ),
                  SizedBox(width: 8),
                  Flexible(
                    child: Text(
                      'Please proceed to your assigned counter or consultation room immediately when your token is displayed.',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: Colors.white70, fontSize: 13),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildHeader(BuildContext context, bool isWide) {
    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: isWide ? 28 : 16,
        vertical: 14,
      ),
      decoration: const BoxDecoration(
        color: Color(0xFF111E42),
        border: Border(
          bottom: BorderSide(color: Color(0xFF1E293B), width: 2),
        ),
      ),
      child: Wrap(
        alignment: WrapAlignment.spaceBetween,
        crossAxisAlignment: WrapCrossAlignment.center,
        spacing: 16,
        runSpacing: 12,
        children: [
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (widget.onClose != null || Navigator.of(context).canPop())
                IconButton(
                  onPressed:
                      widget.onClose ?? () => Navigator.of(context).pop(),
                  icon: const Icon(Icons.arrow_back_rounded),
                  tooltip: 'Back',
                ),
              const Icon(
                Icons.local_hospital_rounded,
                color: Color(0xFF38BDF8),
                size: 30,
              ),
              const SizedBox(width: 12),
              Flexible(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _snapshot?.branch.name ?? 'SlotWise Live Queue',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.w800,
                        color: Colors.white,
                      ),
                    ),
                    const Text(
                      'Public Live Queue Information System',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(fontSize: 12, color: Colors.white60),
                    ),
                  ],
                ),
              ),
            ],
          ),
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (_branches.isNotEmpty)
                ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 260),
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 12),
                    decoration: BoxDecoration(
                      color: const Color(0xFF162447),
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: const Color(0xFF334155)),
                    ),
                    child: DropdownButtonHideUnderline(
                      child: DropdownButton<int>(
                        value: _selectedBranchId,
                        isExpanded: true,
                        dropdownColor: const Color(0xFF162447),
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 14,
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
              const SizedBox(width: 12),
              IconButton(
                onPressed: _selectedBranchId == null
                    ? null
                    : () => _fetchSnapshot(_selectedBranchId!),
                icon: const Icon(Icons.refresh_rounded),
                tooltip: 'Refresh queue now',
              ),
              if (isWide) ...[
                const SizedBox(width: 12),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      _formatLocalClock(_now),
                      style: const TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.w800,
                        color: Color(0xFF38BDF8),
                      ),
                    ),
                    Text(
                      _snapshot?.formattedDate ?? '',
                      style: const TextStyle(
                        fontSize: 12,
                        color: Colors.white60,
                      ),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildBoardBody(bool isWide) {
    final snapshot = _snapshot!;

    final servingPanel = _NowServingPanel(serving: snapshot.serving);
    final waitingPanel = _WaitingQueuePanel(
      waiting: snapshot.waiting,
      waitingCount: snapshot.waitingCount,
    );

    return SingleChildScrollView(
      padding: EdgeInsets.all(isWide ? 28 : 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Wrap(
            spacing: 12,
            runSpacing: 12,
            children: [
              _MetricPill(
                label: 'Now Serving',
                value: '${snapshot.servingCount}',
                accent: const Color(0xFF22C55E),
              ),
              _MetricPill(
                label: 'Waiting',
                value: '${snapshot.waitingCount}',
                accent: const Color(0xFFFBBF24),
              ),
              _MetricPill(
                label: 'Completed Today',
                value: '${snapshot.completedCount}',
                accent: const Color(0xFF38BDF8),
              ),
              _MetricPill(
                label: 'Avg Wait',
                value: '${snapshot.averageWaitTimeMinutes}m',
                accent: const Color(0xFFA78BFA),
              ),
            ],
          ),
          const SizedBox(height: 20),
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
    );
  }
}

class _MetricPill extends StatelessWidget {
  const _MetricPill({
    required this.label,
    required this.value,
    required this.accent,
  });

  final String label;
  final String value;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 12),
      decoration: BoxDecoration(
        color: const Color(0xFF111E42),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFF1E293B)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 10,
            height: 10,
            decoration: BoxDecoration(color: accent, shape: BoxShape.circle),
          ),
          const SizedBox(width: 10),
          Text(
            '$label: ',
            style: const TextStyle(color: Colors.white60, fontSize: 13),
          ),
          Text(
            value,
            style: TextStyle(
              color: accent,
              fontSize: 16,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    );
  }
}

class _NowServingPanel extends StatelessWidget {
  const _NowServingPanel({required this.serving});

  final List<QueueTokenItem> serving;

  @override
  Widget build(BuildContext context) {
    final top = serving.isNotEmpty ? serving.first : null;
    final others = serving.length > 1 ? serving.sublist(1) : const <QueueTokenItem>[];

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 32, vertical: 40),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFF0F244A), Color(0xFF163163)],
        ),
        borderRadius: BorderRadius.circular(24),
        border: Border.all(color: const Color(0xFF0284C7), width: 2),
        boxShadow: const [
          BoxShadow(
            color: Color(0x440284C7),
            blurRadius: 28,
            spreadRadius: 2,
          ),
        ],
      ),
      child: Column(
        children: [
          const Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(
                Icons.notifications_active_rounded,
                color: Color(0xFFFBBF24),
                size: 24,
              ),
              SizedBox(width: 8),
              Text(
                'NOW SERVING',
                style: TextStyle(
                  fontSize: 18,
                  fontWeight: FontWeight.w800,
                  letterSpacing: 3,
                  color: Colors.white70,
                ),
              ),
            ],
          ),
          const SizedBox(height: 24),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              top?.tokenNumber ?? '----',
              style: const TextStyle(
                fontSize: 96,
                fontWeight: FontWeight.w900,
                letterSpacing: 3,
                color: Color(0xFF38BDF8),
                height: 1.05,
              ),
            ),
          ),
          const SizedBox(height: 20),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 10),
            decoration: BoxDecoration(
              color: const Color(0xFF22C55E),
              borderRadius: BorderRadius.circular(14),
            ),
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                top?.counterNumber ?? 'Please Wait',
                style: const TextStyle(
                  fontSize: 26,
                  fontWeight: FontWeight.w900,
                  color: Color(0xFF064E3B),
                ),
              ),
            ),
          ),
          const SizedBox(height: 18),
          Text(
            top?.serviceName ?? 'Waiting for next call...',
            textAlign: TextAlign.center,
            style: const TextStyle(
              fontSize: 20,
              fontWeight: FontWeight.w600,
              color: Colors.white70,
            ),
          ),
          if (others.isNotEmpty) ...[
            const Divider(height: 40, color: Color(0xFF1E3A6E)),
            const Align(
              alignment: Alignment.centerLeft,
              child: Text(
                'ALSO SERVING',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 1.5,
                  color: Colors.white54,
                ),
              ),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 12,
              runSpacing: 12,
              children: others.map((token) {
                return Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 16,
                    vertical: 10,
                  ),
                  decoration: BoxDecoration(
                    color: const Color(0xFF0B1C3D),
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: const Color(0xFF1E3A6E)),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        token.tokenNumber,
                        style: const TextStyle(
                          fontSize: 20,
                          fontWeight: FontWeight.w800,
                          color: Color(0xFF38BDF8),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Text(
                        token.counterNumber ?? '',
                        style: const TextStyle(
                          fontSize: 14,
                          fontWeight: FontWeight.w700,
                          color: Color(0xFF22C55E),
                        ),
                      ),
                    ],
                  ),
                );
              }).toList(),
            ),
          ],
        ],
      ),
    );
  }
}

class _WaitingQueuePanel extends StatelessWidget {
  const _WaitingQueuePanel({
    required this.waiting,
    required this.waitingCount,
  });

  final List<QueueTokenItem> waiting;
  final int waitingCount;

  @override
  Widget build(BuildContext context) {
    final visibleWaiting = waiting.take(8).toList();

    return Container(
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        color: const Color(0xFF111E42),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: const Color(0xFF1E293B)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              const Icon(
                Icons.format_list_numbered_rounded,
                color: Color(0xFFFBBF24),
              ),
              const SizedBox(width: 10),
              const Expanded(
                child: Text(
                  'Next Up',
                  style: TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.w800,
                    color: Colors.white,
                  ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 5,
                ),
                decoration: BoxDecoration(
                  color: const Color(0xFFFBBF24),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Text(
                  '$waitingCount Waiting',
                  style: const TextStyle(
                    color: Color(0xFF0F172A),
                    fontWeight: FontWeight.w800,
                    fontSize: 13,
                  ),
                ),
              ),
            ],
          ),
          const Divider(height: 28, color: Color(0xFF1E293B)),
          if (visibleWaiting.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 48),
              child: Column(
                children: [
                  Icon(
                    Icons.done_all_rounded,
                    size: 44,
                    color: Colors.white38,
                  ),
                  SizedBox(height: 12),
                  Text(
                    'Queue is currently clear',
                    style: TextStyle(
                      fontSize: 16,
                      color: Colors.white60,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            )
          else
            for (final token in visibleWaiting)
              Container(
                margin: const EdgeInsets.only(bottom: 10),
                padding: const EdgeInsets.symmetric(
                  horizontal: 18,
                  vertical: 14,
                ),
                decoration: BoxDecoration(
                  color: const Color(0xFF162447),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: Colors.white10),
                ),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            token.tokenNumber,
                            style: const TextStyle(
                              fontSize: 24,
                              fontWeight: FontWeight.w800,
                              color: Color(0xFFFBBF24),
                            ),
                          ),
                          if (token.serviceName != null)
                            Text(
                              token.serviceName!,
                              style: const TextStyle(
                                fontSize: 13,
                                color: Colors.white70,
                              ),
                            ),
                        ],
                      ),
                    ),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 10,
                            vertical: 4,
                          ),
                          decoration: BoxDecoration(
                            color: token.priority == 1
                                ? const Color(0xFF0284C7)
                                : const Color(0xFF334155),
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: Text(
                            token.priorityLabel.toUpperCase(),
                            style: const TextStyle(
                              fontSize: 11,
                              fontWeight: FontWeight.w700,
                              color: Colors.white,
                            ),
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'Wait: ${token.waitMinutesElapsed}m',
                          style: const TextStyle(
                            fontSize: 12,
                            color: Colors.white54,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
        ],
      ),
    );
  }
}
