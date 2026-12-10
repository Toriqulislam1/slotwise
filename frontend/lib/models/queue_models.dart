class BranchOption {
  const BranchOption({
    required this.id,
    required this.name,
    required this.code,
    required this.timezone,
    this.city,
    this.address,
    this.serviceIds = const [],
  });

  final int id;
  final String name;
  final String code;
  final String timezone;
  final String? city;
  final String? address;
  final List<int> serviceIds;

  factory BranchOption.fromJson(Map<String, dynamic> json) {
    final rawServiceIds = json['service_ids'];
    final serviceIds = rawServiceIds is List
        ? rawServiceIds.map((e) => (e as num).toInt()).toList()
        : const <int>[];

    return BranchOption(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      code: (json['code'] as String?) ?? '',
      timezone: (json['timezone'] as String?) ?? 'UTC',
      city: json['city'] as String?,
      address: json['address'] as String?,
      serviceIds: serviceIds,
    );
  }
}

class QueueTokenItem {
  const QueueTokenItem({
    required this.id,
    required this.tokenNumber,
    required this.status,
    required this.priority,
    required this.priorityLabel,
    required this.waitMinutesElapsed,
    this.serviceId,
    this.counterNumber,
    this.customerName,
    this.serviceName,
    this.serviceDurationMinutes,
    this.branchName,
    this.providerName,
    this.calledTime,
    this.servingStartTime,
    this.recallCount = 0,
    this.appointmentReference,
    this.appointmentNotes,
  });

  final int id;
  final String tokenNumber;
  final String status;
  final int priority;
  final String priorityLabel;
  final int waitMinutesElapsed;
  final int? serviceId;
  final String? counterNumber;
  final String? customerName;
  final String? serviceName;
  final int? serviceDurationMinutes;
  final String? branchName;
  final String? providerName;
  final String? calledTime;
  final String? servingStartTime;
  final int recallCount;
  final String? appointmentReference;
  final String? appointmentNotes;

  factory QueueTokenItem.fromJson(Map<String, dynamic> json) {
    final service = json['service'];
    final branch = json['branch'];
    final provider = json['provider'];
    final appointment = json['appointment'];

    return QueueTokenItem(
      id: (json['id'] as num).toInt(),
      tokenNumber: (json['token_number'] as String?) ?? '',
      status: (json['status'] as String?) ?? 'waiting',
      priority: (json['priority'] as num?)?.toInt() ?? 2,
      priorityLabel: (json['priority_label'] as String?) ?? 'Walk-In',
      waitMinutesElapsed:
          (json['wait_minutes_elapsed'] as num?)?.toInt() ?? 0,
      serviceId: (json['service_id'] as num?)?.toInt() ??
          (service is Map<String, dynamic>
              ? (service['id'] as num?)?.toInt()
              : null),
      counterNumber: json['counter_number'] as String?,
      customerName: json['customer_name'] as String?,
      serviceName: service is Map<String, dynamic>
          ? service['name'] as String?
          : null,
      serviceDurationMinutes: service is Map<String, dynamic>
          ? (service['duration_minutes'] as num?)?.toInt()
          : null,
      branchName: branch is Map<String, dynamic>
          ? branch['name'] as String?
          : null,
      providerName: provider is Map<String, dynamic>
          ? provider['name'] as String?
          : null,
      calledTime: json['called_time'] as String?,
      servingStartTime: json['serving_start_time'] as String?,
      recallCount: (json['recall_count'] as num?)?.toInt() ?? 0,
      appointmentReference: appointment is Map<String, dynamic>
          ? appointment['reference_code'] as String?
          : null,
      appointmentNotes: appointment is Map<String, dynamic>
          ? appointment['notes'] as String?
          : null,
    );
  }
}

class DisplaySnapshot {
  const DisplaySnapshot({
    required this.branch,
    required this.date,
    required this.formattedDate,
    required this.currentTime,
    required this.serving,
    required this.waiting,
    required this.servingCount,
    required this.waitingCount,
    required this.completedCount,
    required this.averageWaitTimeMinutes,
  });

  final BranchOption branch;
  final String date;
  final String formattedDate;
  final String currentTime;
  final List<QueueTokenItem> serving;
  final List<QueueTokenItem> waiting;
  final int servingCount;
  final int waitingCount;
  final int completedCount;
  final int averageWaitTimeMinutes;

  factory DisplaySnapshot.fromJson(Map<String, dynamic> json) {
    final servingList = (json['serving'] as List<dynamic>? ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(QueueTokenItem.fromJson)
        .toList();
    final waitingList = (json['waiting'] as List<dynamic>? ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(QueueTokenItem.fromJson)
        .toList();

    return DisplaySnapshot(
      branch: BranchOption.fromJson(
        (json['branch'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
      ),
      date: (json['date'] as String?) ?? '',
      formattedDate: (json['formatted_date'] as String?) ?? '',
      currentTime: (json['current_time'] as String?) ?? '',
      serving: servingList,
      waiting: waitingList,
      servingCount: (json['serving_count'] as num?)?.toInt() ?? 0,
      waitingCount: (json['waiting_count'] as num?)?.toInt() ?? 0,
      completedCount: (json['completed_count'] as num?)?.toInt() ?? 0,
      averageWaitTimeMinutes:
          (json['average_wait_time_minutes'] as num?)?.toInt() ?? 0,
    );
  }
}

class QueueTrackerData {
  const QueueTrackerData({
    required this.token,
    required this.tokensAhead,
    required this.estimatedWaitMinutes,
    required this.serving,
    required this.waitingCount,
    required this.servingCount,
  });

  final QueueTokenItem token;
  final int tokensAhead;
  final int estimatedWaitMinutes;
  final List<QueueTokenItem> serving;
  final int waitingCount;
  final int servingCount;

  factory QueueTrackerData.fromJson(Map<String, dynamic> json) {
    final snapshot =
        (json['branch_snapshot'] as Map<String, dynamic>?) ??
        const <String, dynamic>{};
    final servingList = (snapshot['serving'] as List<dynamic>? ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(QueueTokenItem.fromJson)
        .toList();

    return QueueTrackerData(
      token: QueueTokenItem.fromJson(
        (json['token'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
      ),
      tokensAhead: (json['tokens_ahead'] as num?)?.toInt() ?? 0,
      estimatedWaitMinutes:
          (json['estimated_wait_minutes'] as num?)?.toInt() ?? 0,
      serving: servingList,
      waitingCount: (snapshot['waiting_count'] as num?)?.toInt() ?? 0,
      servingCount: (snapshot['serving_count'] as num?)?.toInt() ?? 0,
    );
  }
}
