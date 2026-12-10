import 'booking_models.dart';
import 'queue_models.dart';

class ReceptionDeskData {
  const ReceptionDeskData({
    required this.branch,
    required this.canSwitchBranch,
    required this.branches,
    required this.today,
    required this.formattedDate,
    required this.search,
    required this.todayAppointments,
    required this.serving,
    required this.waiting,
    required this.servingCount,
    required this.waitingCount,
    required this.completedCount,
    required this.averageWaitTimeMinutes,
    required this.services,
    required this.providers,
    required this.counters,
  });

  final BranchOption branch;
  final bool canSwitchBranch;
  final List<BranchOption> branches;
  final String today;
  final String formattedDate;
  final String search;
  final List<AppointmentItem> todayAppointments;
  final List<QueueTokenItem> serving;
  final List<QueueTokenItem> waiting;
  final int servingCount;
  final int waitingCount;
  final int completedCount;
  final int averageWaitTimeMinutes;
  final List<ServiceOption> services;
  final List<ProviderOption> providers;
  final List<String> counters;

  factory ReceptionDeskData.fromJson(Map<String, dynamic> json) {
    final snapshot =
        (json['queue_snapshot'] as Map<String, dynamic>?) ??
        const <String, dynamic>{};

    return ReceptionDeskData(
      branch: BranchOption.fromJson(
        (json['branch'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
      ),
      canSwitchBranch: (json['can_switch_branch'] as bool?) ?? false,
      branches: (json['branches'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(BranchOption.fromJson)
          .toList(),
      today: (json['today'] as String?) ?? '',
      formattedDate: (json['formatted_date'] as String?) ?? '',
      search: (json['search'] as String?) ?? '',
      todayAppointments:
          (json['today_appointments'] as List<dynamic>? ?? const [])
              .whereType<Map<String, dynamic>>()
              .map(AppointmentItem.fromJson)
              .toList(),
      serving: (snapshot['serving'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(QueueTokenItem.fromJson)
          .toList(),
      waiting: (snapshot['waiting'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(QueueTokenItem.fromJson)
          .toList(),
      servingCount: (snapshot['serving_count'] as num?)?.toInt() ?? 0,
      waitingCount: (snapshot['waiting_count'] as num?)?.toInt() ?? 0,
      completedCount: (snapshot['completed_count'] as num?)?.toInt() ?? 0,
      averageWaitTimeMinutes:
          (snapshot['average_wait_time_minutes'] as num?)?.toInt() ?? 0,
      services: (json['services'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ServiceOption.fromJson)
          .toList(),
      providers: (json['providers'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProviderOption.fromJson)
          .toList(),
      counters: (json['counters'] as List<dynamic>? ?? const ['Counter 1'])
          .map((e) => e.toString())
          .toList(),
    );
  }
}

class ProviderQueueData {
  const ProviderQueueData({
    required this.provider,
    required this.canSwitchProvider,
    required this.providers,
    required this.branch,
    required this.today,
    required this.formattedDate,
    required this.currentlyServing,
    required this.waitingTokens,
    required this.todayAppointments,
  });

  final ProviderOption provider;
  final bool canSwitchProvider;
  final List<ProviderOption> providers;
  final BranchOption branch;
  final String today;
  final String formattedDate;
  final QueueTokenItem? currentlyServing;
  final List<QueueTokenItem> waitingTokens;
  final List<AppointmentItem> todayAppointments;

  factory ProviderQueueData.fromJson(Map<String, dynamic> json) {
    final servingJson = json['currently_serving'];

    return ProviderQueueData(
      provider: ProviderOption.fromJson(
        (json['provider'] as Map<String, dynamic>?) ??
            const <String, dynamic>{},
      ),
      canSwitchProvider: (json['can_switch_provider'] as bool?) ?? false,
      providers: (json['providers'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProviderOption.fromJson)
          .toList(),
      branch: BranchOption.fromJson(
        (json['branch'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
      ),
      today: (json['today'] as String?) ?? '',
      formattedDate: (json['formatted_date'] as String?) ?? '',
      currentlyServing: servingJson is Map<String, dynamic>
          ? QueueTokenItem.fromJson(servingJson)
          : null,
      waitingTokens: (json['waiting_tokens'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(QueueTokenItem.fromJson)
          .toList(),
      todayAppointments:
          (json['today_appointments'] as List<dynamic>? ?? const [])
              .whereType<Map<String, dynamic>>()
              .map(AppointmentItem.fromJson)
              .toList(),
    );
  }
}
