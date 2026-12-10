import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:slotwise_frontend/config/api_config.dart';
import 'package:slotwise_frontend/main.dart';
import 'package:slotwise_frontend/services/api_client.dart';
import 'package:slotwise_frontend/services/auth_service.dart';

Map<String, dynamic> _userPayload({
  required int id,
  required String name,
  required String email,
  required List<String> roles,
}) {
  return {
    'id': id,
    'name': name,
    'email': email,
    'phone': '+8801711000000',
    'avatar': null,
    'status': 'active',
    'branch_id': 1,
    'roles': roles,
    'primary_role': roles.first,
    'branch': {
      'id': 1,
      'name': 'Dhaka Central Facility',
      'code': 'DHK-01',
      'timezone': 'Asia/Dhaka',
    },
    'provider': null,
  };
}

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues(<String, Object>{});
  });

  group('AuthService', () {
    test('login persists token, restoreSession recovers user, logout clears token', () async {
      var logoutCalled = false;

      final mockClient = MockClient((request) async {
        if (request.url.path.endsWith('/auth/login')) {
          return http.Response(
            jsonEncode({
              'message': 'Login successful.',
              'token': 'test-token-123',
              'token_type': 'Bearer',
              'user': _userPayload(
                id: 5,
                name: 'John Doe',
                email: 'customer@slotwise.com',
                roles: ['Customer'],
              ),
            }),
            200,
          );
        }

        if (request.url.path.endsWith('/auth/me')) {
          expect(request.headers['Authorization'], 'Bearer test-token-123');
          return http.Response(
            jsonEncode({
              'user': _userPayload(
                id: 5,
                name: 'John Doe',
                email: 'customer@slotwise.com',
                roles: ['Customer'],
              ),
            }),
            200,
          );
        }

        if (request.url.path.endsWith('/auth/logout')) {
          logoutCalled = true;
          return http.Response(
            jsonEncode({'message': 'You have been successfully logged out.'}),
            200,
          );
        }

        return http.Response('{}', 404);
      });

      final authService = AuthService(
        apiClient: ApiClient(
          baseUrl: 'http://127.0.0.1:8000/api/v1',
          httpClient: mockClient,
        ),
      );

      await authService.login(
        email: 'customer@slotwise.com',
        password: 'password123',
      );

      expect(authService.isAuthenticated, isTrue);
      expect(authService.user?.displayRole, 'Customer');

      final prefs = await SharedPreferences.getInstance();
      expect(prefs.getString(ApiConfig.tokenStorageKey), 'test-token-123');

      final restoredAuth = AuthService(
        apiClient: ApiClient(
          baseUrl: 'http://127.0.0.1:8000/api/v1',
          httpClient: mockClient,
        ),
      );
      await restoredAuth.restoreSession();

      expect(restoredAuth.isAuthenticated, isTrue);
      expect(restoredAuth.user?.email, 'customer@slotwise.com');

      await restoredAuth.logout();
      expect(logoutCalled, isTrue);
      expect(restoredAuth.isAuthenticated, isFalse);
      expect(prefs.getString(ApiConfig.tokenStorageKey), isNull);
    });

    test('restoreSession clears stored token when /auth/me returns 401', () async {
      SharedPreferences.setMockInitialValues(<String, Object>{
        ApiConfig.tokenStorageKey: 'expired-token',
      });

      final mockClient = MockClient((request) async {
        return http.Response(
          jsonEncode({'message': 'Unauthenticated.'}),
          401,
        );
      });

      final authService = AuthService(
        apiClient: ApiClient(
          baseUrl: 'http://127.0.0.1:8000/api/v1',
          httpClient: mockClient,
        ),
      );

      await authService.restoreSession();

      expect(authService.isAuthenticated, isFalse);
      final prefs = await SharedPreferences.getInstance();
      expect(prefs.getString(ApiConfig.tokenStorageKey), isNull);
    });
  });

  group('Auth UI & Role-Aware Shell', () {
    testWidgets('shows login screen, fills demo credentials, and toggles to register', (tester) async {
      final authService = AuthService(
        apiClient: ApiClient(
          httpClient: MockClient((_) async => http.Response('{}', 401)),
        ),
      );

      await tester.pumpWidget(SlotWiseApp(authService: authService));
      await tester.pumpAndSettle();

      expect(find.text('Welcome Back'), findsOneWidget);
      expect(find.text('DEMO FAST LOGIN'), findsOneWidget);

      await tester.ensureVisible(find.text('Super Admin'));
      await tester.tap(find.text('Super Admin'));
      await tester.pump();

      expect(find.text('superadmin@slotwise.com'), findsOneWidget);

      await tester.ensureVisible(find.text('Register as Customer'));
      await tester.tap(find.text('Register as Customer'));
      await tester.pumpAndSettle();

      expect(find.text('Create Account'), findsWidgets);
    });

    testWidgets('Customer only sees customer tabs in AppShell', (tester) async {
      tester.view.physicalSize = const Size(1280, 800);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      SharedPreferences.setMockInitialValues(<String, Object>{
        ApiConfig.tokenStorageKey: 'customer-token',
      });

      final authService = AuthService(
        apiClient: ApiClient(
          httpClient: MockClient((_) async {
            return http.Response(
              jsonEncode({
                'user': _userPayload(
                  id: 7,
                  name: 'John Doe',
                  email: 'customer@slotwise.com',
                  roles: ['Customer'],
                ),
              }),
              200,
            );
          }),
        ),
      );

      await tester.pumpWidget(SlotWiseApp(authService: authService));
      await tester.pumpAndSettle();

      expect(find.text('My Appointments'), findsWidgets);
      expect(find.text('Book Appointment'), findsOneWidget);
      expect(find.text('Admin Dashboard'), findsNothing);
      expect(find.text('Reception Desk'), findsNothing);
      expect(find.text('Provider Console'), findsNothing);
    });

    testWidgets('Super Admin sees all role tabs and lands on Admin Dashboard', (tester) async {
      tester.view.physicalSize = const Size(1280, 800);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      SharedPreferences.setMockInitialValues(<String, Object>{
        ApiConfig.tokenStorageKey: 'admin-token',
      });

      final authService = AuthService(
        apiClient: ApiClient(
          httpClient: MockClient((_) async {
            return http.Response(
              jsonEncode({
                'user': _userPayload(
                  id: 1,
                  name: 'Global Super Admin',
                  email: 'superadmin@slotwise.com',
                  roles: ['Super Admin'],
                ),
              }),
              200,
            );
          }),
        ),
      );

      await tester.pumpWidget(SlotWiseApp(authService: authService));
      await tester.pumpAndSettle();

      expect(find.text('Admin Dashboard'), findsWidgets);
      expect(find.text('Reports & Analytics'), findsOneWidget);
      expect(find.text('Reception Desk'), findsOneWidget);
      expect(find.text('Provider Console'), findsOneWidget);
      expect(find.text('My Appointments'), findsOneWidget);
      expect(find.text('Book Appointment'), findsOneWidget);
    });
  });
}
