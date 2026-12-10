import 'booking_models.dart';
import 'queue_models.dart';

class AdminKpis {
  const AdminKpis({
    required this.totalAppointments,
    required this.todayAppointments,
    required this.confirmedAppointments,
    required this.completedAppointments,
    required this.cancelledAppointments,
    required this.totalCustomers,
    required this.currentlyWaiting,
    required this.currentlyServing,
  });

  final int totalAppointments;
  final int todayAppointments;
  final int confirmedAppointments;
  final int completedAppointments;
  final int cancelledAppointments;
  final int totalCustomers;
  final int currentlyWaiting;
  final int currentlyServing;

  factory AdminKpis.fromJson(Map<String, dynamic> json) {
    return AdminKpis(
      totalAppointments: (json['total_appointments'] as num?)?.toInt() ?? 0,
      todayAppointments: (json['today_appointments'] as num?)?.toInt() ?? 0,
      confirmedAppointments:
          (json['confirmed_appointments'] as num?)?.toInt() ?? 0,
      completedAppointments:
          (json['completed_appointments'] as num?)?.toInt() ?? 0,
      cancelledAppointments:
          (json['cancelled_appointments'] as num?)?.toInt() ?? 0,
      totalCustomers: (json['total_customers'] as num?)?.toInt() ?? 0,
      currentlyWaiting: (json['currently_waiting'] as num?)?.toInt() ?? 0,
      currentlyServing: (json['currently_serving'] as num?)?.toInt() ?? 0,
    );
  }
}

class BranchStatItem {
  const BranchStatItem({
    required this.id,
    required this.name,
    required this.code,
    required this.timezone,
    required this.todayAppointments,
    required this.waitingTokens,
    required this.totalAppointments,
    this.city,
  });

  final int id;
  final String name;
  final String code;
  final String? city;
  final String timezone;
  final int todayAppointments;
  final int waitingTokens;
  final int totalAppointments;

  factory BranchStatItem.fromJson(Map<String, dynamic> json) {
    return BranchStatItem(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      code: (json['code'] as String?) ?? '',
      city: json['city'] as String?,
      timezone: (json['timezone'] as String?) ?? 'UTC',
      todayAppointments: (json['today_appointments'] as num?)?.toInt() ?? 0,
      waitingTokens: (json['waiting_tokens'] as num?)?.toInt() ?? 0,
      totalAppointments: (json['total_appointments'] as num?)?.toInt() ?? 0,
    );
  }
}

class ServiceStatItem {
  const ServiceStatItem({
    required this.id,
    required this.name,
    required this.appointmentsCount,
  });

  final int id;
  final String name;
  final int appointmentsCount;

  factory ServiceStatItem.fromJson(Map<String, dynamic> json) {
    return ServiceStatItem(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      appointmentsCount: (json['appointments_count'] as num?)?.toInt() ?? 0,
    );
  }
}

class ProviderStatItem {
  const ProviderStatItem({
    required this.id,
    required this.name,
    required this.totalAppointments,
    required this.completedAppointments,
    this.specialization,
    this.roomNumber,
  });

  final int id;
  final String name;
  final String? specialization;
  final String? roomNumber;
  final int totalAppointments;
  final int completedAppointments;

  factory ProviderStatItem.fromJson(Map<String, dynamic> json) {
    return ProviderStatItem(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      specialization: json['specialization'] as String?,
      roomNumber: json['room_number'] as String?,
      totalAppointments: (json['total_appointments'] as num?)?.toInt() ?? 0,
      completedAppointments:
          (json['completed_appointments'] as num?)?.toInt() ?? 0,
    );
  }
}

class AdminDashboardData {
  const AdminDashboardData({
    required this.canSwitchBranch,
    required this.branches,
    required this.kpis,
    required this.branchStats,
    required this.serviceStats,
    required this.providerStats,
    required this.recentAppointments,
    this.selectedBranchId,
  });

  final bool canSwitchBranch;
  final int? selectedBranchId;
  final List<BranchOption> branches;
  final AdminKpis kpis;
  final List<BranchStatItem> branchStats;
  final List<ServiceStatItem> serviceStats;
  final List<ProviderStatItem> providerStats;
  final List<AppointmentItem> recentAppointments;

  factory AdminDashboardData.fromJson(Map<String, dynamic> json) {
    return AdminDashboardData(
      canSwitchBranch: (json['can_switch_branch'] as bool?) ?? false,
      selectedBranchId: (json['selected_branch_id'] as num?)?.toInt(),
      branches: (json['branches'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(BranchOption.fromJson)
          .toList(),
      kpis: AdminKpis.fromJson(
        (json['kpis'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
      ),
      branchStats: (json['branch_stats'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(BranchStatItem.fromJson)
          .toList(),
      serviceStats: (json['service_stats'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ServiceStatItem.fromJson)
          .toList(),
      providerStats: (json['provider_stats'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProviderStatItem.fromJson)
          .toList(),
      recentAppointments:
          (json['recent_appointments'] as List<dynamic>? ?? const [])
              .whereType<Map<String, dynamic>>()
              .map(AppointmentItem.fromJson)
              .toList(),
    );
  }
}

class ReportKpis {
  const ReportKpis({
    required this.totalCount,
    required this.completedCount,
    required this.cancelledCount,
    required this.noShowCount,
    required this.completionRate,
    required this.lossRate,
    required this.queueAvgWaitMinutes,
    required this.queueAvgServiceMinutes,
  });

  final int totalCount;
  final int completedCount;
  final int cancelledCount;
  final int noShowCount;
  final double completionRate;
  final double lossRate;
  final int queueAvgWaitMinutes;
  final int queueAvgServiceMinutes;

  factory ReportKpis.fromJson(Map<String, dynamic> json) {
    return ReportKpis(
      totalCount: (json['total_count'] as num?)?.toInt() ?? 0,
      completedCount: (json['completed_count'] as num?)?.toInt() ?? 0,
      cancelledCount: (json['cancelled_count'] as num?)?.toInt() ?? 0,
      noShowCount: (json['no_show_count'] as num?)?.toInt() ?? 0,
      completionRate: (json['completion_rate'] as num?)?.toDouble() ?? 0,
      lossRate: (json['loss_rate'] as num?)?.toDouble() ?? 0,
      queueAvgWaitMinutes:
          (json['queue_avg_wait_minutes'] as num?)?.toInt() ?? 0,
      queueAvgServiceMinutes:
          (json['queue_avg_service_minutes'] as num?)?.toInt() ?? 0,
    );
  }
}

class ReportPagination {
  const ReportPagination({
    required this.currentPage,
    required this.lastPage,
    required this.perPage,
    required this.total,
  });

  final int currentPage;
  final int lastPage;
  final int perPage;
  final int total;

  factory ReportPagination.fromJson(Map<String, dynamic> json) {
    return ReportPagination(
      currentPage: (json['current_page'] as num?)?.toInt() ?? 1,
      lastPage: (json['last_page'] as num?)?.toInt() ?? 1,
      perPage: (json['per_page'] as num?)?.toInt() ?? 15,
      total: (json['total'] as num?)?.toInt() ?? 0,
    );
  }
}

class AdminReportsData {
  const AdminReportsData({
    required this.canSwitchBranch,
    required this.startDate,
    required this.endDate,
    required this.kpis,
    required this.appointments,
    required this.pagination,
    required this.branches,
    required this.services,
    required this.providers,
    required this.statuses,
    this.branchId,
    this.serviceId,
    this.providerId,
    this.status,
  });

  final bool canSwitchBranch;
  final String startDate;
  final String endDate;
  final int? branchId;
  final int? serviceId;
  final int? providerId;
  final String? status;
  final ReportKpis kpis;
  final List<AppointmentItem> appointments;
  final ReportPagination pagination;
  final List<BranchOption> branches;
  final List<ServiceOption> services;
  final List<ProviderOption> providers;
  final List<String> statuses;

  factory AdminReportsData.fromJson(Map<String, dynamic> json) {
    final filters =
        (json['filters'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final options =
        (json['options'] as Map<String, dynamic>?) ?? const <String, dynamic>{};

    return AdminReportsData(
      canSwitchBranch: (json['can_switch_branch'] as bool?) ?? false,
      startDate: (filters['start_date'] as String?) ?? '',
      endDate: (filters['end_date'] as String?) ?? '',
      branchId: (filters['branch_id'] as num?)?.toInt(),
      serviceId: (filters['service_id'] as num?)?.toInt(),
      providerId: (filters['provider_id'] as num?)?.toInt(),
      status: filters['status'] as String?,
      kpis: ReportKpis.fromJson(
        (json['kpis'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
      ),
      appointments: (json['appointments'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(AppointmentItem.fromJson)
          .toList(),
      pagination: ReportPagination.fromJson(
        (json['pagination'] as Map<String, dynamic>?) ??
            const <String, dynamic>{},
      ),
      branches: (options['branches'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(BranchOption.fromJson)
          .toList(),
      services: (options['services'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ServiceOption.fromJson)
          .toList(),
      providers: (options['providers'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProviderOption.fromJson)
          .toList(),
      statuses: (options['statuses'] as List<dynamic>? ?? const [])
          .map((e) => e.toString())
          .toList(),
    );
  }
}
