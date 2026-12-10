import 'package:flutter/material.dart';

import 'screens/auth/login_screen.dart';
import 'screens/auth/register_screen.dart';
import 'screens/display/display_board_screen.dart';
import 'screens/shell/app_shell.dart';
import 'services/admin_service.dart';
import 'services/api_client.dart';
import 'services/auth_service.dart';
import 'services/customer_service.dart';
import 'services/display_service.dart';
import 'services/provider_service.dart';
import 'services/reception_service.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const SlotWiseApp());
}

class SlotWiseApp extends StatefulWidget {
  const SlotWiseApp({
    super.key,
    this.authService,
    this.displayService,
    this.customerService,
    this.receptionService,
    this.providerService,
    this.adminService,
    this.restoreSessionOnStart = true,
    this.pollInterval = const Duration(seconds: 5),
  });

  final AuthService? authService;
  final DisplayService? displayService;
  final CustomerService? customerService;
  final ReceptionService? receptionService;
  final ProviderService? providerService;
  final AdminService? adminService;
  final bool restoreSessionOnStart;
  final Duration? pollInterval;

  @override
  State<SlotWiseApp> createState() => _SlotWiseAppState();
}

class _SlotWiseAppState extends State<SlotWiseApp> {
  late final AuthService _authService;
  late final DisplayService _displayService;
  late final CustomerService _customerService;
  late final ReceptionService _receptionService;
  late final ProviderService _providerService;
  late final AdminService _adminService;
  bool _ownsAuthService = false;
  bool _showRegister = false;
  bool _showDisplayBoard = false;

  @override
  void initState() {
    super.initState();
    if (widget.authService != null) {
      _authService = widget.authService!;
    } else {
      _authService = AuthService(apiClient: ApiClient());
      _ownsAuthService = true;
    }

    final sharedClient = _authService.apiClient;
    _displayService =
        widget.displayService ?? DisplayService(apiClient: sharedClient);
    _customerService =
        widget.customerService ?? CustomerService(apiClient: sharedClient);
    _receptionService =
        widget.receptionService ?? ReceptionService(apiClient: sharedClient);
    _providerService =
        widget.providerService ?? ProviderService(apiClient: sharedClient);
    _adminService =
        widget.adminService ?? AdminService(apiClient: sharedClient);

    if (widget.restoreSessionOnStart) {
      _authService.restoreSession();
    }
  }

  @override
  void dispose() {
    if (_ownsAuthService) {
      _authService.dispose();
    }
    super.dispose();
  }

  ThemeData _buildTheme() {
    const primary = Color(0xFF0284C7);
    const border = Color(0xFFE2E8F0);

    return ThemeData(
      useMaterial3: true,
      colorScheme: ColorScheme.fromSeed(
        seedColor: primary,
        primary: primary,
        surface: Colors.white,
      ),
      scaffoldBackgroundColor: const Color(0xFFF8FAFC),
      appBarTheme: const AppBarTheme(
        backgroundColor: Colors.white,
        foregroundColor: Color(0xFF0F172A),
        elevation: 0,
        scrolledUnderElevation: 0,
        surfaceTintColor: Colors.transparent,
        shape: Border(
          bottom: BorderSide(color: border),
        ),
      ),
      cardTheme: CardThemeData(
        color: Colors.white,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: const BorderSide(color: border),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 14,
          vertical: 14,
        ),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(10),
          borderSide: const BorderSide(color: border),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(10),
          borderSide: const BorderSide(color: border),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(10),
          borderSide: const BorderSide(color: primary, width: 1.5),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: primary,
          foregroundColor: Colors.white,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(10),
          ),
          textStyle: const TextStyle(
            fontWeight: FontWeight.w600,
            fontSize: 15,
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'SlotWise',
      debugShowCheckedModeBanner: false,
      theme: _buildTheme(),
      home: ListenableBuilder(
        listenable: _authService,
        builder: (context, _) {
          if (_showDisplayBoard) {
            return DisplayBoardScreen(
              displayService: _displayService,
              initialBranchId: _authService.user?.branchId,
              pollInterval: widget.pollInterval,
              onClose: () {
                setState(() {
                  _showDisplayBoard = false;
                });
              },
            );
          }

          if (_authService.isInitializing) {
            return const Scaffold(
              body: Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    CircularProgressIndicator(),
                    SizedBox(height: 14),
                    Text(
                      'Restoring session...',
                      style: TextStyle(color: Color(0xFF64748B)),
                    ),
                  ],
                ),
              ),
            );
          }

          if (_authService.isAuthenticated) {
            return AppShell(
              authService: _authService,
              customerService: _customerService,
              receptionService: _receptionService,
              providerService: _providerService,
              adminService: _adminService,
              pollInterval: widget.pollInterval,
              onOpenDisplayBoard: () {
                setState(() {
                  _showDisplayBoard = true;
                });
              },
            );
          }

          if (_showRegister) {
            return RegisterScreen(
              authService: _authService,
              onSwitchToLogin: () {
                setState(() {
                  _showRegister = false;
                });
              },
            );
          }

          return LoginScreen(
            authService: _authService,
            onSwitchToRegister: () {
              setState(() {
                _showRegister = true;
              });
            },
            onOpenDisplayBoard: () {
              setState(() {
                _showDisplayBoard = true;
              });
            },
          );
        },
      ),
    );
  }
}
