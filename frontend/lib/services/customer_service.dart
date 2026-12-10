import '../models/booking_models.dart';
import '../models/queue_models.dart';
import 'api_client.dart';

class CustomerService {
  const CustomerService({required this.apiClient});

  final ApiClient apiClient;

  Future<CustomerDashboardData> fetchAppointments() async {
    final response = await apiClient.get('/customer/appointments');
    return CustomerDashboardData.fromJson(response);
  }

  Future<BookingOptionsData> fetchBookingOptions() async {
    final response = await apiClient.get('/customer/booking-options');
    return BookingOptionsData.fromJson(response);
  }

  Future<SlotsResponse> fetchSlots({
    required int branchId,
    required int serviceId,
    required String date,
    int? providerId,
  }) async {
    final response = await apiClient.get(
      '/slots',
      queryParameters: {
        'branch_id': branchId,
        'service_id': serviceId,
        'date': date,
        'provider_id': ?providerId,
      },
    );
    return SlotsResponse.fromJson(response);
  }

  Future<AppointmentItem> bookAppointment({
    required int branchId,
    required int serviceId,
    required String appointmentDate,
    required String startTime,
    required String customerName,
    required String customerPhone,
    int? providerId,
    String? customerEmail,
    String? notes,
  }) async {
    final response = await apiClient.post(
      '/customer/appointments',
      body: {
        'branch_id': branchId,
        'service_id': serviceId,
        'provider_id': ?providerId,
        'appointment_date': appointmentDate,
        'start_time': startTime,
        'customer_name': customerName.trim(),
        'customer_phone': customerPhone.trim(),
        if (customerEmail != null && customerEmail.trim().isNotEmpty)
          'customer_email': customerEmail.trim(),
        if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      },
    );

    return AppointmentItem.fromJson(
      (response['appointment'] as Map<String, dynamic>?) ??
          const <String, dynamic>{},
    );
  }

  Future<AppointmentItem> cancelAppointment({
    required int appointmentId,
    required String reason,
  }) async {
    final response = await apiClient.post(
      '/customer/appointments/$appointmentId/cancel',
      body: {
        'cancellation_reason': reason.trim(),
      },
    );

    return AppointmentItem.fromJson(
      (response['appointment'] as Map<String, dynamic>?) ??
          const <String, dynamic>{},
    );
  }

  Future<QueueTrackerData> fetchQueueTracker(int tokenId) async {
    final response = await apiClient.get('/customer/queue/$tokenId');
    return QueueTrackerData.fromJson(response);
  }
}
