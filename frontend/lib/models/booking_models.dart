import 'queue_models.dart';

class ServiceOption {
  const ServiceOption({
    required this.id,
    required this.name,
    required this.durationMinutes,
    required this.price,
    this.description,
    this.tokenPrefix,
  });

  final int id;
  final String name;
  final int durationMinutes;
  final double price;
  final String? description;
  final String? tokenPrefix;

  factory ServiceOption.fromJson(Map<String, dynamic> json) {
    return ServiceOption(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      durationMinutes: (json['duration_minutes'] as num?)?.toInt() ?? 15,
      price: (json['price'] as num?)?.toDouble() ?? 0,
      description: json['description'] as String?,
      tokenPrefix: json['token_prefix'] as String?,
    );
  }
}

class ProviderOption {
  const ProviderOption({
    required this.id,
    required this.name,
    this.specialization,
    this.roomNumber,
    this.bio,
    this.branchIds = const [],
    this.serviceIds = const [],
  });

  final int id;
  final String name;
  final String? specialization;
  final String? roomNumber;
  final String? bio;
  final List<int> branchIds;
  final List<int> serviceIds;

  factory ProviderOption.fromJson(Map<String, dynamic> json) {
    final rawBranchIds = json['branch_ids'];
    final rawServiceIds = json['service_ids'];

    return ProviderOption(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      specialization: json['specialization'] as String?,
      roomNumber: json['room_number'] as String?,
      bio: json['bio'] as String?,
      branchIds: rawBranchIds is List
          ? rawBranchIds.map((e) => (e as num).toInt()).toList()
          : const [],
      serviceIds: rawServiceIds is List
          ? rawServiceIds.map((e) => (e as num).toInt()).toList()
          : const [],
    );
  }
}

class BookingOptionsData {
  const BookingOptionsData({
    required this.branches,
    required this.services,
    required this.providers,
  });

  final List<BranchOption> branches;
  final List<ServiceOption> services;
  final List<ProviderOption> providers;

  factory BookingOptionsData.fromJson(Map<String, dynamic> json) {
    return BookingOptionsData(
      branches: (json['branches'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(BranchOption.fromJson)
          .toList(),
      services: (json['services'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ServiceOption.fromJson)
          .toList(),
      providers: (json['providers'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProviderOption.fromJson)
          .toList(),
    );
  }
}

class TimeSlotItem {
  const TimeSlotItem({
    required this.startTime,
    required this.endTime,
    required this.formattedStart,
    required this.formattedEnd,
    required this.available,
    required this.availableProvidersCount,
  });

  final String startTime;
  final String endTime;
  final String formattedStart;
  final String formattedEnd;
  final bool available;
  final int availableProvidersCount;

  factory TimeSlotItem.fromJson(Map<String, dynamic> json) {
    final providers = json['available_providers'];
    return TimeSlotItem(
      startTime: (json['start_time'] as String?) ?? '',
      endTime: (json['end_time'] as String?) ?? '',
      formattedStart: (json['formatted_start'] as String?) ?? '',
      formattedEnd: (json['formatted_end'] as String?) ?? '',
      available: (json['available'] as bool?) ?? false,
      availableProvidersCount: providers is List ? providers.length : 0,
    );
  }
}

class SlotsResponse {
  const SlotsResponse({
    required this.success,
    required this.date,
    required this.slots,
    this.message,
    this.dayName,
    this.availableSlotsCount = 0,
  });

  final bool success;
  final String date;
  final List<TimeSlotItem> slots;
  final String? message;
  final String? dayName;
  final int availableSlotsCount;

  factory SlotsResponse.fromJson(Map<String, dynamic> json) {
    final slotList = (json['slots'] as List<dynamic>? ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(TimeSlotItem.fromJson)
        .toList();

    return SlotsResponse(
      success: (json['success'] as bool?) ?? false,
      date: (json['date'] as String?) ?? '',
      slots: slotList,
      message: json['message'] as String?,
      dayName: json['day_name'] as String?,
      availableSlotsCount:
          (json['available_slots_count'] as num?)?.toInt() ?? 0,
    );
  }
}

class AppointmentItem {
  const AppointmentItem({
    required this.id,
    required this.referenceCode,
    required this.appointmentDate,
    required this.formattedDate,
    required this.formattedStart,
    required this.formattedEnd,
    required this.durationMinutes,
    required this.status,
    required this.canBeCancelled,
    required this.branchName,
    required this.serviceName,
    this.canBeCheckedIn = false,
    this.customerName,
    this.customerPhone,
    this.providerName,
    this.providerRoom,
    this.notes,
    this.cancellationReason,
    this.queueTokenId,
    this.queueTokenNumber,
    this.queueTokenStatus,
  });

  final int id;
  final String referenceCode;
  final String appointmentDate;
  final String formattedDate;
  final String formattedStart;
  final String formattedEnd;
  final int durationMinutes;
  final String status;
  final bool canBeCancelled;
  final bool canBeCheckedIn;
  final String? customerName;
  final String? customerPhone;
  final String branchName;
  final String serviceName;
  final String? providerName;
  final String? providerRoom;
  final String? notes;
  final String? cancellationReason;
  final int? queueTokenId;
  final String? queueTokenNumber;
  final String? queueTokenStatus;

  factory AppointmentItem.fromJson(Map<String, dynamic> json) {
    final branch = json['branch'];
    final service = json['service'];
    final provider = json['provider'];
    final queueToken = json['queue_token'];

    return AppointmentItem(
      id: (json['id'] as num).toInt(),
      referenceCode: (json['reference_code'] as String?) ?? '',
      appointmentDate: (json['appointment_date'] as String?) ?? '',
      formattedDate:
          (json['formatted_date'] as String?) ??
          (json['appointment_date'] as String?) ??
          '',
      formattedStart:
          (json['formatted_start'] as String?) ??
          (json['start_time'] as String?) ??
          '',
      formattedEnd:
          (json['formatted_end'] as String?) ??
          (json['end_time'] as String?) ??
          '',
      durationMinutes: (json['duration_minutes'] as num?)?.toInt() ?? 15,
      status: (json['status'] as String?) ?? 'confirmed',
      canBeCancelled: (json['can_be_cancelled'] as bool?) ?? false,
      canBeCheckedIn: (json['can_be_checked_in'] as bool?) ?? false,
      customerName: json['customer_name'] as String?,
      customerPhone: json['customer_phone'] as String?,
      branchName: branch is Map<String, dynamic>
          ? (branch['name'] as String?) ?? 'Branch'
          : 'Branch',
      serviceName: service is Map<String, dynamic>
          ? (service['name'] as String?) ?? 'Service'
          : 'Service',
      providerName: provider is Map<String, dynamic>
          ? provider['name'] as String?
          : null,
      providerRoom: provider is Map<String, dynamic>
          ? provider['room_number'] as String?
          : null,
      notes: json['notes'] as String?,
      cancellationReason: json['cancellation_reason'] as String?,
      queueTokenId: queueToken is Map<String, dynamic>
          ? (queueToken['id'] as num?)?.toInt()
          : null,
      queueTokenNumber: queueToken is Map<String, dynamic>
          ? queueToken['token_number'] as String?
          : null,
      queueTokenStatus: queueToken is Map<String, dynamic>
          ? queueToken['status'] as String?
          : null,
    );
  }
}

class CustomerDashboardData {
  const CustomerDashboardData({
    required this.upcomingAppointments,
    required this.pastAppointments,
    required this.activeTokens,
  });

  final List<AppointmentItem> upcomingAppointments;
  final List<AppointmentItem> pastAppointments;
  final List<QueueTokenItem> activeTokens;

  factory CustomerDashboardData.fromJson(Map<String, dynamic> json) {
    return CustomerDashboardData(
      upcomingAppointments:
          (json['upcoming_appointments'] as List<dynamic>? ?? const [])
              .whereType<Map<String, dynamic>>()
              .map(AppointmentItem.fromJson)
              .toList(),
      pastAppointments:
          (json['past_appointments'] as List<dynamic>? ?? const [])
              .whereType<Map<String, dynamic>>()
              .map(AppointmentItem.fromJson)
              .toList(),
      activeTokens: (json['active_tokens'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(QueueTokenItem.fromJson)
          .toList(),
    );
  }
}
