import 'package:flutter/material.dart';

import '../../models/user_model.dart';
import '../../services/auth_service.dart';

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
  });

  final AuthService authService;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  late AppSection _selectedSection;
  int? _lastUserId;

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
      _selectedSection = _defaultSectionFor(user);
    } else if (!allowed.contains(_selectedSection)) {
      _selectedSection = allowed.first;
    }
  }

  Future<void> _handleLogout() async {
    await widget.authService.logout();
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.authService.user!;
    final allowedSections = _allowedSectionsFor(user);
    _syncSelectedSection(user, allowedSections);

    final isWide = MediaQuery.sizeOf(context).width >= 900;
    final theme = Theme.of(context);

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
              selected: section == _selectedSection,
              selectedTileColor: const Color(0xFFF0F9FF),
              selectedColor: theme.colorScheme.primary,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(10),
              ),
              leading: Icon(
                section == _selectedSection
                    ? section.selectedIcon
                    : section.icon,
              ),
              title: Text(
                section.label,
                style: TextStyle(
                  fontWeight: section == _selectedSection
                      ? FontWeight.w600
                      : FontWeight.w500,
                  fontSize: 14,
                ),
              ),
              onTap: () {
                setState(() {
                  _selectedSection = section;
                });
                if (!isWide) {
                  Navigator.of(context).pop();
                }
              },
            ),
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

    final bodyContent = _SectionPlaceholder(
      section: _selectedSection,
      user: user,
      onLogout: _handleLogout,
      isLoggingOut: widget.authService.isLoading,
    );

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
                        Text(
                          _selectedSection.label,
                          style: theme.textTheme.titleMedium?.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const Spacer(),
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
        title: Text(_selectedSection.label),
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

class _SectionPlaceholder extends StatelessWidget {
  const _SectionPlaceholder({
    required this.section,
    required this.user,
    required this.onLogout,
    required this.isLoggingOut,
  });

  final AppSection section;
  final UserModel user;
  final VoidCallback onLogout;
  final bool isLoggingOut;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return SingleChildScrollView(
      padding: const EdgeInsets.all(24),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 840),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Container(
                        padding: const EdgeInsets.all(14),
                        decoration: BoxDecoration(
                          color: const Color(0xFFF0F9FF),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: Icon(
                          section.selectedIcon,
                          size: 28,
                          color: theme.colorScheme.primary,
                        ),
                      ),
                      const SizedBox(width: 16),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Wrap(
                              spacing: 8,
                              runSpacing: 6,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                Text(
                                  section.label,
                                  style: theme.textTheme.titleLarge?.copyWith(
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                                Chip(
                                  label: Text('Scheduled for ${section.phaseNote}'),
                                  visualDensity: VisualDensity.compact,
                                ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            Text(
                              'Signed in as ${user.name} (${user.displayRole}). '
                              'Your Sanctum session is active and role-based navigation is configured.',
                              style: theme.textTheme.bodyMedium?.copyWith(
                                color: const Color(0xFF475569),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 16),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Active Session Details',
                        style: theme.textTheme.titleMedium?.copyWith(
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      const SizedBox(height: 16),
                      _InfoRow(label: 'Name', value: user.name),
                      _InfoRow(label: 'Email', value: user.email),
                      if (user.phone != null && user.phone!.isNotEmpty)
                        _InfoRow(label: 'Phone', value: user.phone!),
                      _InfoRow(
                        label: 'Roles',
                        value: user.roles.isEmpty
                            ? 'Customer'
                            : user.roles.join(', '),
                      ),
                      if (user.branch != null)
                        _InfoRow(
                          label: 'Branch',
                          value: '${user.branch!.name} (${user.branch!.code})',
                        ),
                      if (user.provider != null)
                        _InfoRow(
                          label: 'Provider Room',
                          value:
                              '${user.provider!.roomNumber ?? 'Assigned'} • ${user.provider!.specialization ?? ''}',
                        ),
                      const SizedBox(height: 16),
                      Align(
                        alignment: Alignment.centerRight,
                        child: TextButton.icon(
                          onPressed: isLoggingOut ? null : onLogout,
                          icon: const Icon(Icons.logout_rounded, size: 18),
                          label: const Text('Sign Out'),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _InfoRow extends StatelessWidget {
  const _InfoRow({
    required this.label,
    required this.value,
  });

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 130,
            child: Text(
              label,
              style: const TextStyle(
                color: Color(0xFF64748B),
                fontWeight: FontWeight.w500,
              ),
            ),
          ),
          Expanded(
            child: Text(
              value,
              style: const TextStyle(
                color: Color(0xFF0F172A),
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
