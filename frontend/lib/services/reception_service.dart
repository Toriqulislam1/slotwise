import '../models/operations_models.dart';
import 'api_client.dart';

class ReceptionService {
  const ReceptionService({required this.apiClient});

  final ApiClient apiClient;

  Future<ReceptionDeskData> fetchDesk({
    int? branchId,
    String? search,
  }) async {
    final response = await apiClient.get(
      '/reception/desk',
      queryParameters: {
        'branch_id': ?branchId,
        if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
      },
    );
    return ReceptionDeskData.fromJson(response);
  }

  Future<String> createWalkIn({
    required int branchId,
    required int serviceId,
    required String customerName,
    String? customerPhone,
    int? providerId,
  }) async {
    final response = await apiClient.post(
      '/reception/walkin',
      body: {
        'branch_id': branchId,
        'service_id': serviceId,
        'customer_name': customerName.trim(),
        if (customerPhone != null && customerPhone.trim().isNotEmpty)
          'customer_phone': customerPhone.trim(),
        'provider_id': ?providerId,
      },
    );
    return (response['message'] as String?) ?? 'Walk-in token issued.';
  }

  Future<String> checkIn(int appointmentId) async {
    final response = await apiClient.post('/reception/checkin/$appointmentId');
    return (response['message'] as String?) ?? 'Customer checked in.';
  }

  Future<String> callNext({
    required int branchId,
    required String counterNumber,
    int? serviceId,
  }) async {
    final response = await apiClient.post(
      '/reception/call-next',
      body: {
        'branch_id': branchId,
        'counter_number': counterNumber,
        'service_id': ?serviceId,
      },
    );
    return (response['message'] as String?) ?? 'Next customer called.';
  }

  Future<String> recallToken(int tokenId) async {
    final response = await apiClient.post('/reception/recall/$tokenId');
    return (response['message'] as String?) ?? 'Token recalled.';
  }

  Future<String> completeToken(int tokenId) async {
    final response = await apiClient.post('/reception/complete/$tokenId');
    return (response['message'] as String?) ?? 'Token completed.';
  }

  Future<String> skipToken(int tokenId, {String? reason}) async {
    final response = await apiClient.post(
      '/reception/skip/$tokenId',
      body: {
        if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
      },
    );
    return (response['message'] as String?) ?? 'Token skipped.';
  }

  Future<String> transferToken({
    required int tokenId,
    required int newServiceId,
  }) async {
    final response = await apiClient.post(
      '/reception/transfer/$tokenId',
      body: {
        'new_service_id': newServiceId,
      },
    );
    return (response['message'] as String?) ?? 'Token transferred.';
  }
}
