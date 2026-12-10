import 'package:flutter/material.dart';

import 'screens/auth/login_screen.dart';
import 'screens/auth/register_screen.dart';
import 'screens/shell/app_shell.dart';
import 'services/api_client.dart';
import 'services/auth_service.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const SlotWiseApp());
}

class SlotWiseApp extends StatefulWidget {
  const SlotWiseApp({
    super.key,
    this.authService,
    this.restoreSessionOnStart = true,
  });

  final AuthService? authService;
  final bool restoreSessionOnStart;

  @override
  State<SlotWiseApp> createState() => _SlotWiseAppState();
}

class _SlotWiseAppState extends State<SlotWiseApp> {
  late final AuthService _authService;
  bool _ownsAuthService = false;
  bool _showRegister = false;

  @override
  void initState() {
    super.initState();
    if (widget.authService != null) {
      _authService = widget.authService!;
    } else {
      _authService = AuthService(apiClient: ApiClient());
      _ownsAuthService = true;
    }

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
            return AppShell(authService: _authService);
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
          );
        },
      ),
    );
  }
}
