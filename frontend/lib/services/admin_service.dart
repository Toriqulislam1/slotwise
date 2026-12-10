import '../models/admin_models.dart';
import 'api_client.dart';

class AdminService {
  const AdminService({required this.apiClient});

  final ApiClient apiClient;

  Future<AdminDashboardData> fetchDashboard({int? branchId}) async {
    final response = await apiClient.get(
      '/admin/dashboard',
      queryParameters: {
        'branch_id': ?branchId,
      },
    );
    return AdminDashboardData.fromJson(response);
  }

  Future<AdminReportsData> fetchReports({
    String? startDate,
    String? endDate,
    int? branchId,
    int? serviceId,
    int? providerId,
    String? status,
    int page = 1,
  }) async {
    final response = await apiClient.get(
      '/admin/reports',
      queryParameters: {
        'start_date': ?startDate,
        'end_date': ?endDate,
        'branch_id': ?branchId,
        'service_id': ?serviceId,
        'provider_id': ?providerId,
        'status': ?status,
        'page': page,
      },
    );
    return AdminReportsData.fromJson(response);
  }

  Future<({String body, String filename})> exportCsv({
    String? startDate,
    String? endDate,
    int? branchId,
    int? serviceId,
    int? providerId,
    String? status,
  }) async {
    final result = await apiClient.getRaw(
      '/admin/reports/export',
      queryParameters: {
        'start_date': ?startDate,
        'end_date': ?endDate,
        'branch_id': ?branchId,
        'service_id': ?serviceId,
        'provider_id': ?providerId,
        'status': ?status,
      },
    );
    return (
      body: result.body,
      filename: result.filename ?? 'slotwise_report.csv',
    );
  }
}
