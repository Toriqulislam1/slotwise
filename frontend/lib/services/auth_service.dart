import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../config/api_config.dart';
import '../models/user_model.dart';
import 'api_client.dart';

class AuthService extends ChangeNotifier {
  AuthService({required this.apiClient});

  final ApiClient apiClient;

  UserModel? _user;
  String? _token;
  bool _isInitializing = true;
  bool _isLoading = false;

  UserModel? get user => _user;
  String? get token => _token;
  bool get isInitializing => _isInitializing;
  bool get isLoading => _isLoading;
  bool get isAuthenticated => _user != null && _token != null;

  Future<void> restoreSession() async {
    _isInitializing = true;
    notifyListeners();

    try {
      final prefs = await SharedPreferences.getInstance();
      final savedToken = prefs.getString(ApiConfig.tokenStorageKey);

      if (savedToken == null || savedToken.isEmpty) {
        _clearLocalState();
        return;
      }

      _token = savedToken;
      apiClient.setToken(savedToken);

      final response = await apiClient.get('/auth/me');
      final userJson = response['user'];

      if (userJson is Map<String, dynamic>) {
        _user = UserModel.fromJson(userJson);
      } else {
        await _clearPersistedSession();
      }
    } on ApiException catch (e) {
      if (e.statusCode == 401 || e.statusCode == 403) {
        await _clearPersistedSession();
      } else {
        _clearLocalState();
      }
    } catch (_) {
      _clearLocalState();
    } finally {
      _isInitializing = false;
      notifyListeners();
    }
  }

  Future<void> login({
    required String email,
    required String password,
  }) async {
    _setLoading(true);
    try {
      final response = await apiClient.post(
        '/auth/login',
        body: {
          'email': email.trim(),
          'password': password,
          'device_name': 'flutter-web',
        },
      );

      await _applyAuthResponse(response);
    } finally {
      _setLoading(false);
    }
  }

  Future<void> register({
    required String name,
    required String email,
    required String phone,
    required String password,
    required String passwordConfirmation,
  }) async {
    _setLoading(true);
    try {
      final response = await apiClient.post(
        '/auth/register',
        body: {
          'name': name.trim(),
          'email': email.trim(),
          'phone': phone.trim(),
          'password': password,
          'password_confirmation': passwordConfirmation,
          'device_name': 'flutter-web',
        },
      );

      await _applyAuthResponse(response);
    } finally {
      _setLoading(false);
    }
  }

  Future<void> logout() async {
    _setLoading(true);
    try {
      if (_token != null && _token!.isNotEmpty) {
        try {
          await apiClient.post('/auth/logout');
        } catch (_) {
          // Always clear local session even if server logout fails.
        }
      }
      await _clearPersistedSession();
    } finally {
      _setLoading(false);
    }
  }

  Future<void> _applyAuthResponse(Map<String, dynamic> response) async {
    final token = response['token'] as String?;
    final userJson = response['user'];

    if (token == null || token.isEmpty || userJson is! Map<String, dynamic>) {
      throw const ApiException(
        message: 'Unexpected response format from authentication server.',
      );
    }

    _token = token;
    _user = UserModel.fromJson(userJson);
    apiClient.setToken(token);

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(ApiConfig.tokenStorageKey, token);
    notifyListeners();
  }

  Future<void> _clearPersistedSession() async {
    _clearLocalState();
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(ApiConfig.tokenStorageKey);
  }

  void _clearLocalState() {
    _token = null;
    _user = null;
    apiClient.setToken(null);
  }

  void _setLoading(bool value) {
    _isLoading = value;
    notifyListeners();
  }
}
