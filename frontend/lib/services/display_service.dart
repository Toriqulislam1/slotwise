import '../models/queue_models.dart';
import 'api_client.dart';

class DisplayService {
  const DisplayService({required this.apiClient});

  final ApiClient apiClient;

  Future<List<BranchOption>> fetchBranches() async {
    final response = await apiClient.get('/branches');
    final rawBranches = response['branches'] as List<dynamic>? ?? const [];

    return rawBranches
        .whereType<Map<String, dynamic>>()
        .map(BranchOption.fromJson)
        .toList();
  }

  Future<DisplaySnapshot> fetchDisplaySnapshot(int branchId) async {
    final response = await apiClient.get('/display/$branchId');
    return DisplaySnapshot.fromJson(response);
  }
}
