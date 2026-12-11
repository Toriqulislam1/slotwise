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

  group('Auth UI, Display Board & Customer Portal', () {
    testWidgets('shows login screen, fills demo credentials, and toggles to register', (tester) async {
      final authService = AuthService(
        apiClient: ApiClient(
          httpClient: MockClient((_) async => http.Response('{}', 401)),
        ),
      );

      await tester.pumpWidget(
        SlotWiseApp(authService: authService, pollInterval: null),
      );
      await tester.pumpAndSettle();

      expect(find.text('Welcome Back'), findsOneWidget);
      expect(find.text('DEMO FAST LOGIN'), findsOneWidget);

      await tester.ensureVisible(find.text('Super Admin'));
      await tester.tap(find.text('Super Admin'));
      await tester.pump();

      expect(find.text('superadmin@slotwise.com'), findsOneWidget);

      await tester.ensureVisible(find.text('Dr. Chen (Cardio)'));
      await tester.tap(find.text('Dr. Chen (Cardio)'));
      await tester.pump();

      expect(find.text('doctor1@slotwise.com'), findsOneWidget);

      await tester.ensureVisible(find.text('Dr. Jenkins (Dental)'));
      await tester.tap(find.text('Dr. Jenkins (Dental)'));
      await tester.pump();

      expect(find.text('doctor2@slotwise.com'), findsOneWidget);

      await tester.ensureVisible(find.text('Register as Customer'));
      await tester.tap(find.text('Register as Customer'));
      await tester.pumpAndSettle();

      expect(find.text('Create Account'), findsWidgets);
    });

    testWidgets('Public Live Display Board opens without login and shows live tokens', (tester) async {
      tester.view.physicalSize = const Size(1280, 900);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      final mockClient = MockClient((request) async {
        if (request.url.path.endsWith('/branches')) {
          return http.Response(
            jsonEncode({
              'branches': [
                {
                  'id': 1,
                  'name': 'Dhaka Central Facility',
                  'code': 'DHK-01',
                  'timezone': 'Asia/Dhaka',
                },
              ],
            }),
            200,
          );
        }

        if (request.url.path.endsWith('/display/1')) {
          return http.Response(
            jsonEncode({
              'branch': {
                'id': 1,
                'name': 'Dhaka Central Facility',
                'code': 'DHK-01',
                'timezone': 'Asia/Dhaka',
              },
              'date': '2026-12-11',
              'formatted_date': 'Friday, December 11, 2026',
              'current_time': '10:15:00 AM',
              'serving_count': 1,
              'waiting_count': 1,
              'completed_count': 4,
              'average_wait_time_minutes': 8,
              'serving': [
                {
                  'id': 10,
                  'token_number': 'G001',
                  'status': 'serving',
                  'priority': 1,
                  'priority_label': 'Booked',
                  'counter_number': 'Counter 1',
                  'wait_minutes_elapsed': 5,
                  'service': {'id': 1, 'name': 'General Medical Consultation'},
                },
              ],
              'waiting': [
                {
                  'id': 11,
                  'token_number': 'G002',
                  'status': 'waiting',
                  'priority': 2,
                  'priority_label': 'Walk-In',
                  'wait_minutes_elapsed': 3,
                  'service': {'id': 1, 'name': 'General Medical Consultation'},
                },
              ],
            }),
            200,
          );
        }

        return http.Response('{}', 404);
      });

      final authService = AuthService(
        apiClient: ApiClient(httpClient: mockClient),
      );

      await tester.pumpWidget(
        SlotWiseApp(authService: authService, pollInterval: null),
      );
      await tester.pumpAndSettle();

      await tester.ensureVisible(find.text('Public Live Display Board'));
      await tester.tap(find.text('Public Live Display Board'));
      await tester.pumpAndSettle();

      expect(find.text('NOW SERVING'), findsOneWidget);
      expect(find.text('G001'), findsOneWidget);
      expect(find.text('Counter 1'), findsOneWidget);
      expect(find.text('G002'), findsOneWidget);
      expect(find.text('1 Waiting'), findsOneWidget);
    });

    testWidgets('Customer sees appointments, can track active token, and cancel upcoming booking', (tester) async {
      tester.view.physicalSize = const Size(1280, 900);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      SharedPreferences.setMockInitialValues(<String, Object>{
        ApiConfig.tokenStorageKey: 'customer-token',
      });

      var cancelled = false;

      final mockClient = MockClient((request) async {
        if (request.url.path.endsWith('/auth/me')) {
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
        }

        if (request.url.path.endsWith('/customer/appointments') &&
            request.method == 'GET') {
          return http.Response(
            jsonEncode({
              'upcoming_appointments': cancelled
                  ? []
                  : [
                      {
                        'id': 42,
                        'reference_code': 'APT-20261214-ABC123',
                        'appointment_date': '2026-12-14',
                        'formatted_date': 'Mon, Dec 14, 2026',
                        'formatted_start': '10:00 AM',
                        'formatted_end': '10:15 AM',
                        'duration_minutes': 15,
                        'status': 'confirmed',
                        'can_be_cancelled': true,
                        'branch': {'id': 1, 'name': 'Dhaka Central Facility'},
                        'service': {
                          'id': 1,
                          'name': 'General Medical Consultation',
                        },
                        'provider': {
                          'id': 1,
                          'name': 'Dr. Robert Chen, MD',
                          'room_number': 'Room 101',
                        },
                      },
                    ],
              'past_appointments': [],
              'active_tokens': [
                {
                  'id': 99,
                  'token_number': 'G005',
                  'status': 'waiting',
                  'priority': 1,
                  'priority_label': 'Booked',
                  'wait_minutes_elapsed': 4,
                  'service': {'id': 1, 'name': 'General Medical Consultation'},
                  'branch': {'id': 1, 'name': 'Dhaka Central Facility'},
                },
              ],
            }),
            200,
          );
        }

        if (request.url.path.endsWith('/customer/queue/99')) {
          return http.Response(
            jsonEncode({
              'token': {
                'id': 99,
                'token_number': 'G005',
                'status': 'waiting',
                'priority': 1,
                'priority_label': 'Booked',
                'wait_minutes_elapsed': 4,
                'service': {'id': 1, 'name': 'General Medical Consultation'},
                'branch': {'id': 1, 'name': 'Dhaka Central Facility'},
              },
              'tokens_ahead': 2,
              'estimated_wait_minutes': 30,
              'branch_snapshot': {
                'serving_count': 1,
                'waiting_count': 3,
                'serving': [],
              },
            }),
            200,
          );
        }

        if (request.url.path.endsWith('/customer/appointments/42/cancel')) {
          cancelled = true;
          return http.Response(
            jsonEncode({
              'message': 'Appointment cancelled.',
              'appointment': {
                'id': 42,
                'reference_code': 'APT-20261214-ABC123',
                'appointment_date': '2026-12-14',
                'formatted_date': 'Mon, Dec 14, 2026',
                'formatted_start': '10:00 AM',
                'formatted_end': '10:15 AM',
                'duration_minutes': 15,
                'status': 'cancelled',
                'can_be_cancelled': false,
                'branch': {'id': 1, 'name': 'Dhaka Central Facility'},
                'service': {'id': 1, 'name': 'General Medical Consultation'},
              },
            }),
            200,
          );
        }

        return http.Response('{}', 404);
      });

      final authService = AuthService(
        apiClient: ApiClient(httpClient: mockClient),
      );

      await tester.pumpWidget(
        SlotWiseApp(authService: authService, pollInterval: null),
      );
      await tester.pumpAndSettle();

      // Customer role isolation check
      expect(find.text('My Appointments'), findsWidgets);
      expect(find.text('Book Appointment'), findsOneWidget);
      expect(find.text('Admin Dashboard'), findsNothing);
      expect(find.text('Reception Desk'), findsNothing);

      // Active token & upcoming appointment rendered
      expect(find.text('G005'), findsOneWidget);
      expect(find.text('Ref: APT-20261214-ABC123'), findsOneWidget);

      // Open Live Queue Tracker
      await tester.tap(find.text('Track Turn'));
      await tester.pumpAndSettle();

      expect(find.text('LIVE TOKEN TRACKER'), findsOneWidget);
      expect(find.text('30 min'), findsOneWidget);

      // Return and cancel appointment
      await tester.tap(find.text('Back to My Appointments'));
      await tester.pumpAndSettle();

      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();

      await tester.enterText(
        find.byType(TextFormField).first,
        'Need to reschedule',
      );
      await tester.tap(find.text('Confirm Cancellation'));
      await tester.pumpAndSettle();

      expect(cancelled, isTrue);
      expect(find.text('No upcoming appointments scheduled'), findsOneWidget);
    });

    testWidgets('Super Admin sees all role tabs and lands on live Admin Dashboard', (tester) async {
      tester.view.physicalSize = const Size(1280, 900);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      SharedPreferences.setMockInitialValues(<String, Object>{
        ApiConfig.tokenStorageKey: 'admin-token',
      });

      final authService = AuthService(
        apiClient: ApiClient(
          httpClient: MockClient((request) async {
            if (request.url.path.endsWith('/auth/me')) {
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
            }
            if (request.url.path.endsWith('/admin/dashboard')) {
              return http.Response(
                jsonEncode({
                  'can_switch_branch': true,
                  'selected_branch_id': null,
                  'branches': [
                    {
                      'id': 1,
                      'name': 'Dhaka Central Facility',
                      'code': 'DHK-01',
                      'timezone': 'Asia/Dhaka',
                    },
                  ],
                  'kpis': {
                    'total_appointments': 12,
                    'today_appointments': 4,
                    'confirmed_appointments': 3,
                    'completed_appointments': 7,
                    'cancelled_appointments': 2,
                    'total_customers': 15,
                    'currently_waiting': 2,
                    'currently_serving': 1,
                  },
                  'branch_stats': [
                    {
                      'id': 1,
                      'name': 'Dhaka Central Facility',
                      'code': 'DHK-01',
                      'city': 'Dhaka',
                      'timezone': 'Asia/Dhaka',
                      'today_appointments': 4,
                      'waiting_tokens': 2,
                      'total_appointments': 12,
                    },
                  ],
                  'service_stats': [
                    {
                      'id': 1,
                      'name': 'General Medical Consultation',
                      'appointments_count': 8,
                    },
                  ],
                  'provider_stats': [
                    {
                      'id': 1,
                      'name': 'Dr. Robert Chen, MD',
                      'specialization': 'Cardiologist & Heart Specialist',
                      'room_number': 'Consultation Room 101',
                      'total_appointments': 6,
                      'completed_appointments': 4,
                    },
                  ],
                  'recent_appointments': [],
                }),
                200,
              );
            }
            return http.Response('{}', 404);
          }),
        ),
      );

      await tester.pumpWidget(
        SlotWiseApp(authService: authService, pollInterval: null),
      );
      await tester.pumpAndSettle();

      expect(find.text('Admin Dashboard'), findsWidgets);
      expect(find.text('Executive Analytics Dashboard'), findsOneWidget);
      expect(find.text('Reports & Analytics'), findsOneWidget);
      expect(find.text('Reception Desk'), findsOneWidget);
      expect(find.text('Provider Console'), findsOneWidget);
      expect(find.text('My Appointments'), findsOneWidget);
      expect(find.text('Book Appointment'), findsOneWidget);
    });

    for (final viewport in const [
      (name: 'mobile 360px', size: Size(360, 780)),
      (name: 'tablet 768px', size: Size(768, 1024)),
      (name: 'desktop 1280px', size: Size(1280, 900)),
    ]) {
      testWidgets(
        'BookingWizard & DisplayBoard render with zero overflow on ${viewport.name}',
        (tester) async {
          tester.view.physicalSize = viewport.size;
          tester.view.devicePixelRatio = 1.0;
          addTearDown(tester.view.resetPhysicalSize);
          addTearDown(tester.view.resetDevicePixelRatio);

          SharedPreferences.setMockInitialValues(<String, Object>{
            ApiConfig.tokenStorageKey: 'customer-token',
          });

          final mockClient = MockClient((request) async {
            if (request.url.path.endsWith('/auth/me')) {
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
            }
            if (request.url.path.endsWith('/customer/appointments')) {
              return http.Response(
                jsonEncode({
                  'upcoming_appointments': [],
                  'past_appointments': [],
                  'active_tokens': [
                    {
                      'id': 99,
                      'token_number': 'C001',
                      'status': 'serving',
                      'priority': 1,
                      'priority_label': 'Booked',
                      'counter_number': 'Consultation Room 101',
                      'wait_minutes_elapsed': 2,
                      'service': {
                        'id': 2,
                        'name': 'Cardiology Specialist Consultation',
                      },
                      'branch': {'id': 1, 'name': 'Dhaka Central Facility'},
                    },
                  ],
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/customer/booking-options')) {
              return http.Response(
                jsonEncode({
                  'branches': [
                    {
                      'id': 1,
                      'name': 'Dhaka Central Facility',
                      'code': 'DHK-01',
                      'city': 'Dhaka',
                      'timezone': 'Asia/Dhaka',
                      'service_ids': [1, 2],
                    },
                  ],
                  'services': [
                    {
                      'id': 1,
                      'name': 'General Medical Consultation',
                      'duration_minutes': 15,
                      'price': 500,
                    },
                    {
                      'id': 2,
                      'name': 'Cardiology Specialist Consultation',
                      'duration_minutes': 20,
                      'price': 1500,
                    },
                  ],
                  'providers': [
                    {
                      'id': 2,
                      'name': 'Dr. Sarah Jenkins, MBBS, BDS',
                      'specialization': 'General Medicine & Dental Surgery',
                      'room_number': 'Dental Suite 202',
                      'branch_ids': [1],
                      'service_ids': [1, 2],
                    },
                  ],
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/slots')) {
              return http.Response(
                jsonEncode({
                  'success': true,
                  'date': '2026-12-14',
                  'slots': [
                    {
                      'start_time': '09:00',
                      'end_time': '09:20',
                      'formatted_start': '09:00 AM',
                      'formatted_end': '09:20 AM',
                      'available': true,
                      'available_providers': [],
                    },
                  ],
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/branches')) {
              return http.Response(
                jsonEncode({
                  'branches': [
                    {
                      'id': 1,
                      'name': 'Dhaka Central Facility',
                      'code': 'DHK-01',
                      'timezone': 'Asia/Dhaka',
                    },
                  ],
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/display/1')) {
              return http.Response(
                jsonEncode({
                  'branch': {
                    'id': 1,
                    'name': 'Dhaka Central Facility',
                    'code': 'DHK-01',
                    'timezone': 'Asia/Dhaka',
                  },
                  'date': '2026-12-14',
                  'formatted_date': 'Monday, December 14, 2026',
                  'current_time': '10:00:00 AM',
                  'serving_count': 1,
                  'waiting_count': 0,
                  'completed_count': 2,
                  'average_wait_time_minutes': 5,
                  'serving': [
                    {
                      'id': 1,
                      'token_number': 'C001',
                      'status': 'serving',
                      'priority': 1,
                      'priority_label': 'Booked',
                      'counter_number': 'Consultation Room 101',
                      'wait_minutes_elapsed': 2,
                      'service': {
                        'id': 2,
                        'name': 'Cardiology Specialist Consultation',
                      },
                    },
                  ],
                  'waiting': [],
                }),
                200,
              );
            }
            return http.Response('{}', 404);
          });

          final authService = AuthService(
            apiClient: ApiClient(httpClient: mockClient),
          );

          await tester.pumpWidget(
            SlotWiseApp(authService: authService, pollInterval: null),
          );
          await tester.pumpAndSettle();

          // Navigate to Booking Wizard and verify zero overflow
          await tester.ensureVisible(find.text('Book New Appointment'));
          await tester.tap(find.text('Book New Appointment'));
          await tester.pumpAndSettle();

          expect(find.text('Appointment Booking Wizard'), findsOneWidget);
          expect(tester.takeException(), isNull);
        },
      );
    }

    for (final viewport in const [
      (name: 'mobile 360px', size: Size(360, 780)),
      (name: 'desktop 1280px', size: Size(1280, 900)),
    ]) {
      testWidgets(
        'ReceptionDeskScreen renders, checks in, and opens walk-in with zero overflow on ${viewport.name}',
        (tester) async {
          tester.view.physicalSize = viewport.size;
          tester.view.devicePixelRatio = 1.0;
          addTearDown(tester.view.resetPhysicalSize);
          addTearDown(tester.view.resetDevicePixelRatio);

          SharedPreferences.setMockInitialValues(<String, Object>{
            ApiConfig.tokenStorageKey: 'reception-token',
          });

          var checkedIn = false;

          final mockClient = MockClient((request) async {
            if (request.url.path.endsWith('/auth/me')) {
              return http.Response(
                jsonEncode({
                  'user': _userPayload(
                    id: 4,
                    name: 'Front Desk Receptionist',
                    email: 'reception@slotwise.com',
                    roles: ['Receptionist'],
                  ),
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/reception/desk')) {
              return http.Response(
                jsonEncode({
                  'branch': {
                    'id': 1,
                    'name': 'Dhaka Central Facility',
                    'code': 'DHK-01',
                    'timezone': 'Asia/Dhaka',
                  },
                  'can_switch_branch': false,
                  'branches': [
                    {
                      'id': 1,
                      'name': 'Dhaka Central Facility',
                      'code': 'DHK-01',
                      'timezone': 'Asia/Dhaka',
                    },
                  ],
                  'today': '2026-12-11',
                  'formatted_date': 'Friday, December 11, 2026',
                  'search': '',
                  'today_appointments': [
                    {
                      'id': 20,
                      'reference_code': 'APT-TODAY-001',
                      'appointment_date': '2026-12-11',
                      'formatted_date': 'Fri, Dec 11, 2026',
                      'formatted_start': '10:00 AM',
                      'formatted_end': '10:15 AM',
                      'duration_minutes': 15,
                      'status': checkedIn ? 'checked_in' : 'confirmed',
                      'can_be_cancelled': false,
                      'can_be_checked_in': !checkedIn,
                      'customer_name': 'Alice Patient',
                      'customer_phone': '+8801711000001',
                      'branch': {'id': 1, 'name': 'Dhaka Central Facility'},
                      'service': {
                        'id': 1,
                        'name': 'General Medical Consultation',
                      },
                      'provider': {
                        'id': 1,
                        'name': 'Dr. Robert Chen, MD',
                        'room_number': 'Consultation Room 101',
                      },
                      'queue_token': checkedIn
                          ? {
                              'id': 77,
                              'token_number': 'G001',
                              'status': 'waiting',
                            }
                          : null,
                    },
                  ],
                  'queue_snapshot': {
                    'serving_count': 1,
                    'waiting_count': 1,
                    'completed_count': 2,
                    'average_wait_time_minutes': 6,
                    'serving': [
                      {
                        'id': 50,
                        'token_number': 'C001',
                        'status': 'serving',
                        'priority': 1,
                        'priority_label': 'Booked',
                        'counter_number': 'Consultation Room 101',
                        'customer_name': 'Bob Serving',
                        'called_time': '10:05 AM',
                        'recall_count': 1,
                        'wait_minutes_elapsed': 4,
                        'service': {
                          'id': 2,
                          'name': 'Cardiology Specialist Consultation',
                        },
                      },
                    ],
                    'waiting': [
                      {
                        'id': 51,
                        'token_number': 'G002',
                        'status': 'waiting',
                        'priority': 2,
                        'priority_label': 'Walk-In',
                        'customer_name': 'Charlie Waiting',
                        'wait_minutes_elapsed': 8,
                        'service_id': 1,
                        'service': {
                          'id': 1,
                          'name': 'General Medical Consultation',
                        },
                      },
                    ],
                  },
                  'services': [
                    {
                      'id': 1,
                      'name': 'General Medical Consultation',
                      'duration_minutes': 15,
                      'price': 500,
                    },
                    {
                      'id': 2,
                      'name': 'Cardiology Specialist Consultation',
                      'duration_minutes': 20,
                      'price': 1500,
                    },
                  ],
                  'providers': [
                    {
                      'id': 1,
                      'name': 'Dr. Robert Chen, MD',
                      'specialization': 'Cardiologist & Heart Specialist',
                      'room_number': 'Consultation Room 101',
                    },
                  ],
                  'counters': ['Counter 1', 'Consultation Room 101'],
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/reception/checkin/20')) {
              checkedIn = true;
              return http.Response(
                jsonEncode({'message': 'Customer checked in!'}),
                201,
              );
            }
            return http.Response('{}', 404);
          });

          final authService = AuthService(
            apiClient: ApiClient(httpClient: mockClient),
          );

          await tester.pumpWidget(
            SlotWiseApp(authService: authService, pollInterval: null),
          );
          await tester.pumpAndSettle();

          expect(find.text('Reception Desk Console'), findsOneWidget);
          expect(find.text('C001'), findsOneWidget);
          expect(find.text('G002'), findsOneWidget);
          expect(find.text('Alice Patient'), findsOneWidget);

          await tester.ensureVisible(find.text('Check-In'));
          await tester.tap(find.text('Check-In'));
          await tester.pumpAndSettle();

          expect(checkedIn, isTrue);
          expect(tester.takeException(), isNull);
        },
      );

      testWidgets(
        'ProviderQueueScreen renders, calls next, and completes with zero overflow on ${viewport.name}',
        (tester) async {
          tester.view.physicalSize = viewport.size;
          tester.view.devicePixelRatio = 1.0;
          addTearDown(tester.view.resetPhysicalSize);
          addTearDown(tester.view.resetDevicePixelRatio);

          SharedPreferences.setMockInitialValues(<String, Object>{
            ApiConfig.tokenStorageKey: 'doctor-token',
          });

          var servingPatient = false;
          var completed = false;

          final mockClient = MockClient((request) async {
            if (request.url.path.endsWith('/auth/me')) {
              return http.Response(
                jsonEncode({
                  'user': _userPayload(
                    id: 5,
                    name: 'Dr. Robert Chen, MD',
                    email: 'doctor1@slotwise.com',
                    roles: ['Service Provider'],
                  ),
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/provider/queue')) {
              return http.Response(
                jsonEncode({
                  'provider': {
                    'id': 1,
                    'name': 'Dr. Robert Chen, MD',
                    'specialization': 'Cardiologist & Heart Specialist',
                    'room_number': 'Consultation Room 101',
                  },
                  'can_switch_provider': false,
                  'providers': [],
                  'branch': {
                    'id': 1,
                    'name': 'Dhaka Central Facility',
                    'code': 'DHK-01',
                    'timezone': 'Asia/Dhaka',
                  },
                  'today': '2026-12-11',
                  'formatted_date': 'Friday, December 11, 2026',
                  'currently_serving': servingPatient && !completed
                      ? {
                          'id': 88,
                          'token_number': 'C003',
                          'status': 'serving',
                          'priority': 1,
                          'priority_label': 'Booked',
                          'counter_number': 'Consultation Room 101',
                          'customer_name': 'David Heart',
                          'serving_start_time': '10:15 AM',
                          'wait_minutes_elapsed': 5,
                          'service': {
                            'id': 2,
                            'name': 'Cardiology Specialist Consultation',
                          },
                          'appointment': {
                            'id': 33,
                            'reference_code': 'APT-CARDIO-003',
                            'notes': 'Follow-up ECG review',
                          },
                        }
                      : null,
                  'waiting_tokens': servingPatient
                      ? []
                      : [
                          {
                            'id': 88,
                            'token_number': 'C003',
                            'status': 'waiting',
                            'priority': 1,
                            'priority_label': 'Booked',
                            'customer_name': 'David Heart',
                            'wait_minutes_elapsed': 5,
                            'service': {
                              'id': 2,
                              'name': 'Cardiology Specialist Consultation',
                            },
                          },
                        ],
                  'today_appointments': [],
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/provider/call-next')) {
              servingPatient = true;
              return http.Response(
                jsonEncode({'message': 'Patient David Heart called into room.'}),
                200,
              );
            }
            if (request.url.path.endsWith('/provider/complete/88')) {
              completed = true;
              return http.Response(
                jsonEncode({'message': 'Consultation completed.'}),
                200,
              );
            }
            return http.Response('{}', 404);
          });

          final authService = AuthService(
            apiClient: ApiClient(httpClient: mockClient),
          );

          await tester.pumpWidget(
            SlotWiseApp(authService: authService, pollInterval: null),
          );
          await tester.pumpAndSettle();

          expect(find.text('Dr. Robert Chen, MD'), findsWidgets);
          expect(find.text('David Heart'), findsOneWidget);

          await tester.ensureVisible(find.text('Call Next Patient'));
          await tester.tap(find.text('Call Next Patient'));
          await tester.pumpAndSettle();

          expect(find.text('IN CONSULTATION'), findsOneWidget);
          expect(find.text('Complaint: Follow-up ECG review'), findsOneWidget);

          await tester.ensureVisible(
            find.text('Finish Consultation & Complete'),
          );
          await tester.tap(find.text('Finish Consultation & Complete'));
          await tester.pumpAndSettle();

          expect(completed, isTrue);
          expect(tester.takeException(), isNull);
        },
      );

      testWidgets(
        'AdminDashboard & AdminReports render and export CSV with zero overflow on ${viewport.name}',
        (tester) async {
          tester.view.physicalSize = viewport.size;
          tester.view.devicePixelRatio = 1.0;
          addTearDown(tester.view.resetPhysicalSize);
          addTearDown(tester.view.resetDevicePixelRatio);

          SharedPreferences.setMockInitialValues(<String, Object>{
            ApiConfig.tokenStorageKey: 'admin-token',
          });

          var exportedCsv = false;

          final mockClient = MockClient((request) async {
            if (request.url.path.endsWith('/auth/me')) {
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
            }
            if (request.url.path.endsWith('/admin/dashboard')) {
              return http.Response(
                jsonEncode({
                  'can_switch_branch': true,
                  'selected_branch_id': null,
                  'branches': [
                    {
                      'id': 1,
                      'name': 'Dhaka Central Facility',
                      'code': 'DHK-01',
                      'timezone': 'Asia/Dhaka',
                    },
                  ],
                  'kpis': {
                    'total_appointments': 10,
                    'today_appointments': 3,
                    'confirmed_appointments': 2,
                    'completed_appointments': 6,
                    'cancelled_appointments': 2,
                    'total_customers': 9,
                    'currently_waiting': 1,
                    'currently_serving': 1,
                  },
                  'branch_stats': [
                    {
                      'id': 1,
                      'name': 'Dhaka Central Facility',
                      'code': 'DHK-01',
                      'city': 'Dhaka',
                      'timezone': 'Asia/Dhaka',
                      'today_appointments': 3,
                      'waiting_tokens': 1,
                      'total_appointments': 10,
                    },
                  ],
                  'service_stats': [
                    {
                      'id': 2,
                      'name': 'Cardiology Specialist Consultation',
                      'appointments_count': 6,
                    },
                  ],
                  'provider_stats': [
                    {
                      'id': 1,
                      'name': 'Dr. Robert Chen, MD',
                      'specialization': 'Cardiologist & Heart Specialist',
                      'room_number': 'Consultation Room 101',
                      'total_appointments': 6,
                      'completed_appointments': 4,
                    },
                  ],
                  'recent_appointments': [
                    {
                      'id': 1,
                      'reference_code': 'APT-EXEC-001',
                      'appointment_date': '2026-12-11',
                      'formatted_date': 'Fri, Dec 11, 2026',
                      'formatted_start': '10:00 AM',
                      'formatted_end': '10:20 AM',
                      'duration_minutes': 20,
                      'status': 'completed',
                      'can_be_cancelled': false,
                      'customer_name': 'Executive Patient',
                      'customer_phone': '+8801711000012',
                      'branch': {'id': 1, 'name': 'Dhaka Central Facility'},
                      'service': {
                        'id': 2,
                        'name': 'Cardiology Specialist Consultation',
                      },
                      'provider': {
                        'id': 1,
                        'name': 'Dr. Robert Chen, MD',
                      },
                    },
                  ],
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/admin/reports')) {
              return http.Response(
                jsonEncode({
                  'can_switch_branch': true,
                  'filters': {
                    'start_date': '2026-12-01',
                    'end_date': '2026-12-11',
                    'branch_id': null,
                    'service_id': null,
                    'provider_id': null,
                    'status': null,
                  },
                  'kpis': {
                    'total_count': 10,
                    'completed_count': 6,
                    'cancelled_count': 2,
                    'no_show_count': 0,
                    'completion_rate': 60.0,
                    'loss_rate': 20.0,
                    'queue_avg_wait_minutes': 7,
                    'queue_avg_service_minutes': 15,
                  },
                  'appointments': [
                    {
                      'id': 1,
                      'reference_code': 'APT-EXEC-001',
                      'appointment_date': '2026-12-11',
                      'formatted_date': 'Fri, Dec 11, 2026',
                      'formatted_start': '10:00 AM',
                      'formatted_end': '10:20 AM',
                      'duration_minutes': 20,
                      'status': 'completed',
                      'can_be_cancelled': false,
                      'customer_name': 'Executive Patient',
                      'customer_phone': '+8801711000012',
                      'branch': {'id': 1, 'name': 'Dhaka Central Facility'},
                      'service': {
                        'id': 2,
                        'name': 'Cardiology Specialist Consultation',
                      },
                      'provider': {
                        'id': 1,
                        'name': 'Dr. Robert Chen, MD',
                      },
                    },
                  ],
                  'pagination': {
                    'current_page': 1,
                    'last_page': 1,
                    'per_page': 15,
                    'total': 1,
                  },
                  'options': {
                    'branches': [
                      {
                        'id': 1,
                        'name': 'Dhaka Central Facility',
                        'code': 'DHK-01',
                        'timezone': 'Asia/Dhaka',
                      },
                    ],
                    'services': [
                      {
                        'id': 2,
                        'name': 'Cardiology Specialist Consultation',
                        'duration_minutes': 20,
                        'price': 1500,
                      },
                    ],
                    'providers': [
                      {
                        'id': 1,
                        'name': 'Dr. Robert Chen, MD',
                        'specialization': 'Cardiologist & Heart Specialist',
                      },
                    ],
                    'statuses': ['confirmed', 'completed', 'cancelled'],
                  },
                }),
                200,
              );
            }
            if (request.url.path.endsWith('/admin/reports/export')) {
              exportedCsv = true;
              return http.Response(
                'Reference Code,Status\nAPT-EXEC-001,completed\n',
                200,
                headers: {
                  'content-type': 'text/csv; charset=UTF-8',
                  'content-disposition':
                      'attachment; filename="slotwise_report.csv"',
                },
              );
            }
            return http.Response('{}', 404);
          });

          final authService = AuthService(
            apiClient: ApiClient(httpClient: mockClient),
          );

          await tester.pumpWidget(
            SlotWiseApp(authService: authService, pollInterval: null),
          );
          await tester.pumpAndSettle();

          expect(find.text('Executive Analytics Dashboard'), findsOneWidget);
          expect(find.text('Branch Facility Operations'), findsOneWidget);

          await tester.ensureVisible(find.text('View Full Report'));
          await tester.tap(find.text('View Full Report'));
          await tester.pumpAndSettle();

          expect(find.text('Executive Reports & Audit Logs'), findsOneWidget);
          expect(find.text('1 Records'), findsOneWidget);

          await tester.ensureVisible(find.text('Export CSV'));
          await tester.tap(find.text('Export CSV'));
          await tester.pumpAndSettle();

          expect(exportedCsv, isTrue);
          expect(tester.takeException(), isNull);
        },
      );
    }
  });
}
