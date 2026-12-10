import 'package:flutter/material.dart';

import '../../models/admin_models.dart';
import '../../services/admin_service.dart';
import '../../services/api_client.dart';
import '../../services/csv_downloader.dart';

class AdminReportsScreen extends StatefulWidget {
  const AdminReportsScreen({
    super.key,
    required this.adminService,
  });

  final AdminService adminService;

  @override
  State<AdminReportsScreen> createState() => _AdminReportsScreenState();
}

class _AdminReportsScreenState extends State<AdminReportsScreen> {
  AdminReportsData? _data;
  bool _isLoading = true;
  bool _isExporting = false;
  String? _errorMessage;

  String? _startDate;
  String? _endDate;
  int? _branchId;
  int? _serviceId;
  int? _providerId;
  String? _status;
  int _page = 1;
  int _filterVersion = 0;

  @override
  void initState() {
    super.initState();
    _loadReports();
  }

  String _formatDateIso(DateTime date) {
    final y = date.year.toString().padLeft(4, '0');
    final m = date.month.toString().padLeft(2, '0');
    final d = date.day.toString().padLeft(2, '0');
    return '$y-$m-$d';
  }

  DateTime _parseIsoOrNow(String? iso) {
    if (iso != null && iso.isNotEmpty) {
      final parsed = DateTime.tryParse(iso);
      if (parsed != null) {
        return parsed;
      }
    }
    return DateTime.now();
  }

  Future<void> _loadReports({int? targetPage}) async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
      if (targetPage != null) {
        _page = targetPage;
      }
    });

    try {
      final result = await widget.adminService.fetchReports(
        startDate: _startDate,
        endDate: _endDate,
        branchId: _branchId,
        serviceId: _serviceId,
        providerId: _providerId,
        status: _status,
        page: _page,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _data = result;
        _startDate = result.startDate;
        _endDate = result.endDate;
        _branchId = result.branchId;
        _serviceId = result.serviceId;
        _providerId = result.providerId;
        _status = result.status;
        _page = result.pagination.currentPage;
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
        _errorMessage = 'Failed to load executive reports.';
        _isLoading = false;
      });
    }
  }

  Future<void> _pickDate({required bool isStart}) async {
    final initial = _parseIsoOrNow(isStart ? _startDate : _endDate);
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(2020),
      lastDate: DateTime(2035),
    );
    if (picked != null && mounted) {
      setState(() {
        if (isStart) {
          _startDate = _formatDateIso(picked);
        } else {
          _endDate = _formatDateIso(picked);
        }
      });
    }
  }

  void _resetFilters() {
    setState(() {
      _startDate = null;
      _endDate = null;
      _branchId = null;
      _serviceId = null;
      _providerId = null;
      _status = null;
      _page = 1;
      _filterVersion++;
    });
    _loadReports(targetPage: 1);
  }

  Future<void> _exportCsv() async {
    setState(() {
      _isExporting = true;
    });

    try {
      final result = await widget.adminService.exportCsv(
        startDate: _startDate,
        endDate: _endDate,
        branchId: _branchId,
        serviceId: _serviceId,
        providerId: _providerId,
        status: _status,
      );

      final triggered = downloadCsvFile(
        filename: result.filename,
        content: result.body,
      );

      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            triggered
                ? 'Downloaded ${result.filename}'
                : 'Exported ${result.filename} (${result.body.length} bytes)',
          ),
        ),
      );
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
          _isExporting = false;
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
                onPressed: _loadReports,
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
    final theme = Theme.of(context);

    return RefreshIndicator(
      onRefresh: () => _loadReports(),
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
                            'Executive Reports & Audit Logs',
                            style: theme.textTheme.headlineSmall?.copyWith(
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const SizedBox(height: 2),
                          const Text(
                            'Detailed historical tracking, completion rates, and queue wait analytics',
                            style: TextStyle(color: Color(0xFF64748B)),
                          ),
                        ],
                      ),
                    ),
                    FilledButton.icon(
                      onPressed: _isExporting ? null : _exportCsv,
                      style: FilledButton.styleFrom(
                        backgroundColor: const Color(0xFF16A34A),
                        padding: const EdgeInsets.symmetric(
                          horizontal: 18,
                          vertical: 14,
                        ),
                      ),
                      icon: _isExporting
                          ? const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : const Icon(Icons.download_rounded, size: 18),
                      label: const Text('Export CSV'),
                    ),
                  ],
                ),
                const SizedBox(height: 20),
                _buildFilterCard(data),
                const SizedBox(height: 20),
                _buildKpiStrip(data.kpis),
                const SizedBox(height: 20),
                _buildRecordsCard(data, theme),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildFilterCard(AdminReportsData data) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            LayoutBuilder(
              builder: (context, constraints) {
                final cols = constraints.maxWidth >= 960
                    ? 3
                    : constraints.maxWidth >= 560
                    ? 2
                    : 1;
                final fieldWidth =
                    (constraints.maxWidth - (14 * (cols - 1))) / cols;

                return Wrap(
                  spacing: 14,
                  runSpacing: 14,
                  children: [
                    SizedBox(
                      width: fieldWidth,
                      child: InkWell(
                        onTap: () => _pickDate(isStart: true),
                        borderRadius: BorderRadius.circular(10),
                        child: InputDecorator(
                          decoration: const InputDecoration(
                            labelText: 'Start Date',
                            suffixIcon: Icon(Icons.calendar_today_rounded, size: 18),
                          ),
                          child: Text(_startDate ?? ''),
                        ),
                      ),
                    ),
                    SizedBox(
                      width: fieldWidth,
                      child: InkWell(
                        onTap: () => _pickDate(isStart: false),
                        borderRadius: BorderRadius.circular(10),
                        child: InputDecorator(
                          decoration: const InputDecoration(
                            labelText: 'End Date',
                            suffixIcon: Icon(Icons.calendar_today_rounded, size: 18),
                          ),
                          child: Text(_endDate ?? ''),
                        ),
                      ),
                    ),
                    if (data.canSwitchBranch)
                      SizedBox(
                        width: fieldWidth,
                        child: DropdownButtonFormField<int?>(
                          key: ValueKey('rpt_branch_$_filterVersion'),
                          initialValue: _branchId,
                          isExpanded: true,
                          decoration: const InputDecoration(
                            labelText: 'Branch',
                          ),
                          items: [
                            const DropdownMenuItem<int?>(
                              value: null,
                              child: Text(
                                'All Branches',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                            ...data.branches.map((b) {
                              return DropdownMenuItem<int?>(
                                value: b.id,
                                child: Text(
                                  b.name,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                ),
                              );
                            }),
                          ],
                          onChanged: (v) => setState(() => _branchId = v),
                        ),
                      ),
                    SizedBox(
                      width: fieldWidth,
                      child: DropdownButtonFormField<int?>(
                        key: ValueKey('rpt_service_$_filterVersion'),
                        initialValue: _serviceId,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Service'),
                        items: [
                          const DropdownMenuItem<int?>(
                            value: null,
                            child: Text(
                              'All Services',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          ...data.services.map((s) {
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
                    ),
                    SizedBox(
                      width: fieldWidth,
                      child: DropdownButtonFormField<int?>(
                        key: ValueKey('rpt_provider_$_filterVersion'),
                        initialValue: _providerId,
                        isExpanded: true,
                        decoration: const InputDecoration(
                          labelText: 'Specialist / Doctor',
                        ),
                        items: [
                          const DropdownMenuItem<int?>(
                            value: null,
                            child: Text(
                              'All Specialists',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          ...data.providers.map((p) {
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
                    ),
                    SizedBox(
                      width: fieldWidth,
                      child: DropdownButtonFormField<String?>(
                        key: ValueKey('rpt_status_$_filterVersion'),
                        initialValue: _status,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Status'),
                        items: [
                          const DropdownMenuItem<String?>(
                            value: null,
                            child: Text('All Statuses'),
                          ),
                          ...data.statuses.map((st) {
                            return DropdownMenuItem<String?>(
                              value: st,
                              child: Text(
                                st.replaceAll('_', ' ').toUpperCase(),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                            );
                          }),
                        ],
                        onChanged: (v) => setState(() => _status = v),
                      ),
                    ),
                  ],
                );
              },
            ),
            const SizedBox(height: 16),
            Wrap(
              alignment: WrapAlignment.end,
              spacing: 10,
              runSpacing: 8,
              children: [
                OutlinedButton(
                  onPressed: _isLoading ? null : _resetFilters,
                  child: const Text('Reset Filters'),
                ),
                FilledButton.icon(
                  onPressed: _isLoading
                      ? null
                      : () => _loadReports(targetPage: 1),
                  icon: const Icon(Icons.filter_list_rounded, size: 18),
                  label: const Text('Apply Filter'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildKpiStrip(ReportKpis kpis) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final cols = constraints.maxWidth >= 920
            ? 4
            : constraints.maxWidth >= 520
            ? 2
            : 1;
        final cardWidth = (constraints.maxWidth - (14 * (cols - 1))) / cols;

        return Wrap(
          spacing: 14,
          runSpacing: 14,
          children: [
            SizedBox(
              width: cardWidth,
              child: _ReportMetricCard(
                label: 'TOTAL APPOINTMENTS',
                value: '${kpis.totalCount}',
                detail: 'Within selected range',
                accent: const Color(0xFF0F172A),
              ),
            ),
            SizedBox(
              width: cardWidth,
              child: _ReportMetricCard(
                label: 'COMPLETED VISITS',
                value: '${kpis.completedCount}',
                detail: '${kpis.completionRate}% Completion Rate',
                accent: const Color(0xFF16A34A),
              ),
            ),
            SizedBox(
              width: cardWidth,
              child: _ReportMetricCard(
                label: 'AVG. WAITING TIME',
                value: '${kpis.queueAvgWaitMinutes} min',
                detail: 'Avg Service: ${kpis.queueAvgServiceMinutes} min',
                accent: const Color(0xFF0284C7),
              ),
            ),
            SizedBox(
              width: cardWidth,
              child: _ReportMetricCard(
                label: 'CANCELLED & NO-SHOW',
                value: '${kpis.cancelledCount + kpis.noShowCount}',
                detail: 'Loss Rate: ${kpis.lossRate}%',
                accent: const Color(0xFFDC2626),
              ),
            ),
          ],
        );
      },
    );
  }

  Widget _buildRecordsCard(AdminReportsData data, ThemeData theme) {
    final pagination = data.pagination;

    return Card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    'Filtered Appointment Records',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                Chip(
                  label: Text('${pagination.total} Records'),
                  visualDensity: VisualDensity.compact,
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          if (data.appointments.isEmpty)
            const Padding(
              padding: EdgeInsets.all(36),
              child: Center(
                child: Text(
                  'No appointments found for the selected date range and filters.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: Color(0xFF64748B)),
                ),
              ),
            )
          else ...[
            ListView.separated(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: data.appointments.length,
              separatorBuilder: (_, _) => const Divider(height: 1),
              itemBuilder: (context, index) {
                final apt = data.appointments[index];
                return Padding(
                  padding: const EdgeInsets.all(16),
                  child: Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 12,
                    runSpacing: 8,
                    children: [
                      ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 380),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${apt.customerName ?? 'Patient'} • ${apt.serviceName}',
                              style: const TextStyle(
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              '${apt.branchName} • ${apt.providerName ?? 'Any Specialist'}',
                              style: const TextStyle(
                                fontSize: 13,
                                color: Color(0xFF475569),
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              'Ref: ${apt.referenceCode} • ${apt.customerPhone ?? ''}',
                              style: const TextStyle(
                                fontSize: 12,
                                color: Color(0xFF64748B),
                              ),
                            ),
                          ],
                        ),
                      ),
                      Wrap(
                        spacing: 10,
                        runSpacing: 6,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          Text(
                            '${apt.formattedDate} (${apt.formattedStart})',
                            style: const TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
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
                        ],
                      ),
                    ],
                  ),
                );
              },
            ),
            if (pagination.lastPage > 1) ...[
              const Divider(height: 1),
              Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 20,
                  vertical: 12,
                ),
                child: Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 12,
                  runSpacing: 8,
                  children: [
                    Text(
                      'Page ${pagination.currentPage} of ${pagination.lastPage}',
                      style: const TextStyle(
                        color: Color(0xFF64748B),
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        OutlinedButton(
                          onPressed:
                              !_isLoading && pagination.currentPage > 1
                              ? () => _loadReports(
                                  targetPage: pagination.currentPage - 1,
                                )
                              : null,
                          child: const Text('Previous'),
                        ),
                        const SizedBox(width: 8),
                        OutlinedButton(
                          onPressed:
                              !_isLoading &&
                                  pagination.currentPage < pagination.lastPage
                              ? () => _loadReports(
                                  targetPage: pagination.currentPage + 1,
                                )
                              : null,
                          child: const Text('Next'),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ],
        ],
      ),
    );
  }
}

class _ReportMetricCard extends StatelessWidget {
  const _ReportMetricCard({
    required this.label,
    required this.value,
    required this.detail,
    required this.accent,
  });

  final String label;
  final String value;
  final String detail;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          children: [
            Text(
              label,
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontSize: 11,
                fontWeight: FontWeight.w700,
                color: Color(0xFF64748B),
              ),
            ),
            const SizedBox(height: 6),
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                value,
                style: TextStyle(
                  fontSize: 28,
                  fontWeight: FontWeight.w800,
                  color: accent,
                ),
              ),
            ),
            const SizedBox(height: 4),
            Text(
              detail,
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
            ),
          ],
        ),
      ),
    );
  }
}
