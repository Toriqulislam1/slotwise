import 'package:flutter/material.dart';

import '../../models/user_model.dart';
import '../../services/admin_service.dart';
import '../../services/auth_service.dart';
import '../../services/customer_service.dart';
import '../../services/provider_service.dart';
import '../../services/reception_service.dart';
import '../admin/admin_dashboard_screen.dart';
import '../admin/admin_reports_screen.dart';
import '../customer/booking_wizard_screen.dart';
import '../customer/customer_appointments_screen.dart';
import '../customer/live_queue_tracker_screen.dart';
import '../provider/provider_queue_screen.dart';
import '../reception/reception_desk_screen.dart';

enum AppSection {
  adminDashboard(
    label: 'Admin Dashboard',
    icon: Icons.dashboard_outlined,
    selectedIcon: Icons.dashboard_rounded,
    phaseNote: 'Phase 7',
  ),
  adminReports(
    label: 'Reports & Analytics',
    icon: Icons.assessment_outlined,
    selectedIcon: Icons.assessment_rounded,
    phaseNote: 'Phase 7',
  ),
  receptionDesk(
    label: 'Reception Desk',
    icon: Icons.desktop_windows_outlined,
    selectedIcon: Icons.desktop_windows_rounded,
    phaseNote: 'Phase 5',
  ),
  providerConsole(
    label: 'Provider Console',
    icon: Icons.medical_services_outlined,
    selectedIcon: Icons.medical_services_rounded,
    phaseNote: 'Phase 6',
  ),
  customerAppointments(
    label: 'My Appointments',
    icon: Icons.calendar_month_outlined,
    selectedIcon: Icons.calendar_month_rounded,
    phaseNote: 'Phase 4',
  ),
  bookAppointment(
    label: 'Book Appointment',
    icon: Icons.add_circle_outline_rounded,
    selectedIcon: Icons.add_circle_rounded,
    phaseNote: 'Phase 4',
  );

  const AppSection({
    required this.label,
    required this.icon,
    required this.selectedIcon,
    required this.phaseNote,
  });

  final String label;
  final IconData icon;
  final IconData selectedIcon;
  final String phaseNote;
}

class AppShell extends StatefulWidget {
  const AppShell({
    super.key,
    required this.authService,
    required this.customerService,
    required this.receptionService,
    required this.providerService,
    required this.adminService,
    required this.onOpenDisplayBoard,
    this.pollInterval = const Duration(seconds: 5),
  });

  final AuthService authService;
  final CustomerService customerService;
  final ReceptionService receptionService;
  final ProviderService providerService;
  final AdminService adminService;
  final VoidCallback onOpenDisplayBoard;
  final Duration? pollInterval;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  late AppSection _selectedSection;
  int? _lastUserId;
  int? _trackingTokenId;
  int _appointmentsRefreshKey = 0;

  List<AppSection> _allowedSectionsFor(UserModel user) {
    return [
      if (user.isAdminGroup) AppSection.adminDashboard,
      if (user.isAdminGroup) AppSection.adminReports,
      if (user.canAccessReception) AppSection.receptionDesk,
      if (user.canAccessProvider) AppSection.providerConsole,
      AppSection.customerAppointments,
      AppSection.bookAppointment,
    ];
  }

  AppSection _defaultSectionFor(UserModel user) {
    if (user.isAdminGroup) {
      return AppSection.adminDashboard;
    }
    if (user.hasRole('Receptionist')) {
      return AppSection.receptionDesk;
    }
    if (user.hasRole('Service Provider')) {
      return AppSection.providerConsole;
    }
    return AppSection.customerAppointments;
  }

  void _syncSelectedSection(UserModel user, List<AppSection> allowed) {
    if (_lastUserId != user.id) {
      _lastUserId = user.id;
      _trackingTokenId = null;
      _selectedSection = _defaultSectionFor(user);
    } else if (!allowed.contains(_selectedSection)) {
      _selectedSection = allowed.first;
    }
  }

  Future<void> _handleLogout() async {
    await widget.authService.logout();
  }

  Widget _buildActiveBody(UserModel user) {
    if (_trackingTokenId != null) {
      return LiveQueueTrackerScreen(
        customerService: widget.customerService,
        tokenId: _trackingTokenId!,
        pollInterval: widget.pollInterval,
        onBack: () {
          setState(() {
            _trackingTokenId = null;
            _selectedSection = AppSection.customerAppointments;
          });
        },
      );
    }

    switch (_selectedSection) {
      case AppSection.customerAppointments:
        return CustomerAppointmentsScreen(
          key: ValueKey('appointments_$_appointmentsRefreshKey'),
          customerService: widget.customerService,
          onBookNew: () {
            setState(() {
              _selectedSection = AppSection.bookAppointment;
            });
          },
          onTrackToken: (tokenId) {
            setState(() {
              _trackingTokenId = tokenId;
            });
          },
        );
      case AppSection.bookAppointment:
        return BookingWizardScreen(
          customerService: widget.customerService,
          currentUser: user,
          onBackToAppointments: () {
            setState(() {
              _selectedSection = AppSection.customerAppointments;
            });
          },
          onBookingSuccess: (_) {
            setState(() {
              _appointmentsRefreshKey++;
              _selectedSection = AppSection.customerAppointments;
            });
          },
        );
      case AppSection.receptionDesk:
        return ReceptionDeskScreen(
          receptionService: widget.receptionService,
          pollInterval: widget.pollInterval,
        );
      case AppSection.providerConsole:
        return ProviderQueueScreen(
          providerService: widget.providerService,
          pollInterval: widget.pollInterval,
        );
      case AppSection.adminDashboard:
        return AdminDashboardScreen(
          adminService: widget.adminService,
          onViewReports: () {
            setState(() {
              _selectedSection = AppSection.adminReports;
            });
          },
        );
      case AppSection.adminReports:
        return AdminReportsScreen(
          adminService: widget.adminService,
        );
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.authService.user!;
    final allowedSections = _allowedSectionsFor(user);
    _syncSelectedSection(user, allowedSections);

    final isWide = MediaQuery.sizeOf(context).width >= 900;
    final theme = Theme.of(context);
    final headerTitle = _trackingTokenId != null
        ? 'Live Queue Tracker'
        : _selectedSection.label;

    final navigationList = ListView(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 16),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          child: Row(
            children: [
              Icon(
                Icons.event_available_rounded,
                color: theme.colorScheme.primary,
                size: 26,
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'SlotWise',
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.w700,
                    color: theme.colorScheme.primary,
                  ),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        for (final section in allowedSections)
          Padding(
            padding: const EdgeInsets.only(bottom: 4),
            child: ListTile(
              selected: _trackingTokenId == null && section == _selectedSection,
              selectedTileColor: const Color(0xFFF0F9FF),
              selectedColor: theme.colorScheme.primary,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(10),
              ),
              leading: Icon(
                _trackingTokenId == null && section == _selectedSection
                    ? section.selectedIcon
                    : section.icon,
              ),
              title: Text(
                section.label,
                style: TextStyle(
                  fontWeight:
                      _trackingTokenId == null && section == _selectedSection
                      ? FontWeight.w600
                      : FontWeight.w500,
                  fontSize: 14,
                ),
              ),
              onTap: () {
                setState(() {
                  _trackingTokenId = null;
                  _selectedSection = section;
                });
                if (!isWide) {
                  Navigator.of(context).pop();
                }
              },
            ),
          ),
        const Divider(height: 24),
        ListTile(
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(10),
          ),
          leading: const Icon(Icons.tv_rounded),
          title: const Text(
            'Live Display Board',
            style: TextStyle(fontWeight: FontWeight.w500, fontSize: 14),
          ),
          onTap: () {
            if (!isWide) {
              Navigator.of(context).pop();
            }
            widget.onOpenDisplayBoard();
          },
        ),
      ],
    );

    final userMenu = PopupMenuButton<String>(
      tooltip: 'Account menu',
      onSelected: (value) {
        if (value == 'logout') {
          _handleLogout();
        }
      },
      itemBuilder: (context) => [
        PopupMenuItem<String>(
          enabled: false,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                user.name,
                style: const TextStyle(
                  fontWeight: FontWeight.w700,
                  color: Color(0xFF0F172A),
                ),
              ),
              Text(
                user.email,
                style: const TextStyle(
                  fontSize: 12,
                  color: Color(0xFF64748B),
                ),
              ),
              if (user.branch != null) ...[
                const SizedBox(height: 4),
                Text(
                  user.branch!.name,
                  style: TextStyle(
                    fontSize: 12,
                    color: theme.colorScheme.primary,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ],
            ],
          ),
        ),
        const PopupMenuDivider(),
        const PopupMenuItem<String>(
          value: 'logout',
          child: Row(
            children: [
              Icon(Icons.logout_rounded, size: 18, color: Color(0xFFDC2626)),
              SizedBox(width: 8),
              Text(
                'Sign Out',
                style: TextStyle(color: Color(0xFFDC2626)),
              ),
            ],
          ),
        ),
      ],
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            CircleAvatar(
              radius: 17,
              backgroundColor: theme.colorScheme.primary,
              foregroundColor: Colors.white,
              child: Text(
                user.initials,
                style: const TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
            if (isWide) ...[
              const SizedBox(width: 10),
              Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    user.name,
                    style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                      color: Color(0xFF0F172A),
                    ),
                  ),
                  Text(
                    user.displayRole,
                    style: TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w600,
                      color: theme.colorScheme.primary,
                    ),
                  ),
                ],
              ),
              const SizedBox(width: 4),
              const Icon(
                Icons.keyboard_arrow_down_rounded,
                size: 18,
                color: Color(0xFF64748B),
              ),
            ],
          ],
        ),
      ),
    );

    final bodyContent = _buildActiveBody(user);

    if (isWide) {
      return Scaffold(
        body: Row(
          children: [
            SizedBox(
              width: 248,
              child: Material(
                color: Colors.white,
                shape: const Border(
                  right: BorderSide(color: Color(0xFFE2E8F0)),
                ),
                child: Column(
                  children: [
                    Expanded(child: navigationList),
                    const Divider(height: 1),
                    Padding(
                      padding: const EdgeInsets.all(12),
                      child: OutlinedButton.icon(
                        onPressed: widget.authService.isLoading
                            ? null
                            : _handleLogout,
                        icon: const Icon(Icons.logout_rounded, size: 18),
                        label: const Text('Sign Out'),
                        style: OutlinedButton.styleFrom(
                          minimumSize: const Size.fromHeight(42),
                          foregroundColor: const Color(0xFFDC2626),
                          side: const BorderSide(color: Color(0xFFFECACA)),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
            Expanded(
              child: Column(
                children: [
                  Container(
                    height: 64,
                    padding: const EdgeInsets.symmetric(horizontal: 24),
                    decoration: const BoxDecoration(
                      color: Colors.white,
                      border: Border(
                        bottom: BorderSide(color: Color(0xFFE2E8F0)),
                      ),
                    ),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            headerTitle,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.titleMedium?.copyWith(
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        const SizedBox(width: 12),
                        OutlinedButton.icon(
                          onPressed: widget.onOpenDisplayBoard,
                          icon: const Icon(Icons.tv_rounded, size: 16),
                          label: const Text('Live Display Board'),
                        ),
                        const SizedBox(width: 8),
                        userMenu,
                      ],
                    ),
                  ),
                  Expanded(child: bodyContent),
                ],
              ),
            ),
          ],
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(
        title: Text(headerTitle),
        actions: [userMenu],
      ),
      drawer: Drawer(
        backgroundColor: Colors.white,
        child: SafeArea(
          child: Column(
            children: [
              Expanded(child: navigationList),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(
                  Icons.logout_rounded,
                  color: Color(0xFFDC2626),
                ),
                title: const Text(
                  'Sign Out',
                  style: TextStyle(
                    color: Color(0xFFDC2626),
                    fontWeight: FontWeight.w600,
                  ),
                ),
                onTap: widget.authService.isLoading ? null : _handleLogout,
              ),
            ],
          ),
        ),
      ),
      body: bodyContent,
    );
  }
}
