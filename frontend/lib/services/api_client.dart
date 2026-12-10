import 'dart:convert';

import 'package:http/http.dart' as http;

import '../config/api_config.dart';

class ApiException implements Exception {
  const ApiException({
    required this.message,
    this.statusCode,
    this.fieldErrors = const {},
  });

  final String message;
  final int? statusCode;
  final Map<String, String> fieldErrors;

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient({
    String? baseUrl,
    http.Client? httpClient,
  }) : _baseUrl = (baseUrl ?? ApiConfig.baseUrl).replaceAll(RegExp(r'/+$'), ''),
       _httpClient = httpClient ?? http.Client();

  final String _baseUrl;
  final http.Client _httpClient;
  String? _token;

  String? get token => _token;

  void setToken(String? token) {
    _token = token;
  }

  Uri _buildUri(String path, [Map<String, dynamic>? queryParameters]) {
    final normalizedPath = path.startsWith('/') ? path : '/$path';
    final uri = Uri.parse('$_baseUrl$normalizedPath');

    if (queryParameters == null || queryParameters.isEmpty) {
      return uri;
    }

    final cleanQuery = <String, String>{};
    for (final entry in queryParameters.entries) {
      if (entry.value != null && entry.value.toString().isNotEmpty) {
        cleanQuery[entry.key] = entry.value.toString();
      }
    }

    return uri.replace(queryParameters: cleanQuery);
  }

  Map<String, String> _headers() {
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (_token != null && _token!.isNotEmpty) 'Authorization': 'Bearer $_token',
    };
  }

  Future<Map<String, dynamic>> get(
    String path, {
    Map<String, dynamic>? queryParameters,
  }) async {
    try {
      final response = await _httpClient.get(
        _buildUri(path, queryParameters),
        headers: _headers(),
      );
      return _handleResponse(response);
    } on ApiException {
      rethrow;
    } catch (_) {
      throw const ApiException(
        message: 'Unable to reach the server. Please check that the backend API is running.',
      );
    }
  }

  Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    try {
      final response = await _httpClient.post(
        _buildUri(path),
        headers: _headers(),
        body: jsonEncode(body ?? const <String, dynamic>{}),
      );
      return _handleResponse(response);
    } on ApiException {
      rethrow;
    } catch (_) {
      throw const ApiException(
        message: 'Unable to reach the server. Please check that the backend API is running.',
      );
    }
  }

  Future<({String body, String? filename})> getRaw(
    String path, {
    Map<String, dynamic>? queryParameters,
  }) async {
    try {
      final response = await _httpClient.get(
        _buildUri(path, queryParameters),
        headers: {
          'Accept': 'text/csv, application/json',
          if (_token != null && _token!.isNotEmpty)
            'Authorization': 'Bearer $_token',
        },
      );

      if (response.statusCode >= 200 && response.statusCode < 300) {
        final disposition = response.headers['content-disposition'];
        String? filename;
        if (disposition != null) {
          final match = RegExp(r'filename="?([^";]+)"?').firstMatch(disposition);
          filename = match?.group(1);
        }
        return (body: response.body, filename: filename);
      }

      _handleResponse(response);
      throw ApiException(
        message: 'Export failed with status ${response.statusCode}.',
        statusCode: response.statusCode,
      );
    } on ApiException {
      rethrow;
    } catch (_) {
      throw const ApiException(
        message:
            'Unable to reach the server. Please check that the backend API is running.',
      );
    }
  }

  Map<String, dynamic> _handleResponse(http.Response response) {
    Map<String, dynamic> decoded = const <String, dynamic>{};

    if (response.body.isNotEmpty) {
      try {
        final raw = jsonDecode(response.body);
        if (raw is Map<String, dynamic>) {
          decoded = raw;
        }
      } catch (_) {
        decoded = const <String, dynamic>{};
      }
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }

    final fieldErrors = <String, String>{};
    final rawErrors = decoded['errors'];
    if (rawErrors is Map<String, dynamic>) {
      for (final entry in rawErrors.entries) {
        final value = entry.value;
        if (value is List && value.isNotEmpty) {
          fieldErrors[entry.key] = value.first.toString();
        } else if (value is String && value.isNotEmpty) {
          fieldErrors[entry.key] = value;
        }
      }
    }

    final message =
        (decoded['message'] as String?) ??
        (fieldErrors.isNotEmpty
            ? fieldErrors.values.first
            : 'Request failed with status ${response.statusCode}.');

    throw ApiException(
      message: message,
      statusCode: response.statusCode,
      fieldErrors: fieldErrors,
    );
  }
}
