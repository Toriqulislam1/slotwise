import '../models/operations_models.dart';
import 'api_client.dart';

class ProviderService {
  const ProviderService({required this.apiClient});

  final ApiClient apiClient;

  Future<ProviderQueueData> fetchQueue({int? providerId}) async {
    final response = await apiClient.get(
      '/provider/queue',
      queryParameters: {
        'provider_id': ?providerId,
      },
    );
    return ProviderQueueData.fromJson(response);
  }

  Future<String> callNext({int? providerId}) async {
    final response = await apiClient.post(
      '/provider/call-next',
      body: {
        'provider_id': ?providerId,
      },
    );
    return (response['message'] as String?) ?? 'Next patient called.';
  }

  Future<String> completeToken(int tokenId, {int? providerId}) async {
    final response = await apiClient.post(
      '/provider/complete/$tokenId',
      body: {
        'provider_id': ?providerId,
      },
    );
    return (response['message'] as String?) ?? 'Consultation completed.';
  }
}
