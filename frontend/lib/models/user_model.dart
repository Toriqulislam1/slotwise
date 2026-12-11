class BranchSummary {
  const BranchSummary({
    required this.id,
    required this.name,
    required this.code,
    required this.timezone,
  });

  final int id;
  final String name;
  final String code;
  final String timezone;

  factory BranchSummary.fromJson(Map<String, dynamic> json) {
    return BranchSummary(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      code: (json['code'] as String?) ?? '',
      timezone: (json['timezone'] as String?) ?? 'UTC',
    );
  }
}

class ProviderSummary {
  const ProviderSummary({
    required this.id,
    required this.specialization,
    required this.roomNumber,
    required this.isActive,
  });

  final int id;
  final String? specialization;
  final String? roomNumber;
  final bool isActive;

  factory ProviderSummary.fromJson(Map<String, dynamic> json) {
    return ProviderSummary(
      id: (json['id'] as num).toInt(),
      specialization: json['specialization'] as String?,
      roomNumber: json['room_number'] as String?,
      isActive: (json['is_active'] as bool?) ?? true,
    );
  }
}

class UserModel {
  const UserModel({
    required this.id,
    required this.name,
    required this.email,
    required this.status,
    required this.roles,
    this.phone,
    this.avatar,
    this.branchId,
    this.primaryRole,
    this.branch,
    this.provider,
  });

  final int id;
  final String name;
  final String email;
  final String? phone;
  final String? avatar;
  final String status;
  final int? branchId;
  final List<String> roles;
  final String? primaryRole;
  final BranchSummary? branch;
  final ProviderSummary? provider;

  factory UserModel.fromJson(Map<String, dynamic> json) {
    final rawRoles = (json['roles'] as List<dynamic>? ?? const [])
        .map((role) => role.toString())
        .toList();

    final branchJson = json['branch'];
    final providerJson = json['provider'];

    return UserModel(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      email: (json['email'] as String?) ?? '',
      phone: json['phone'] as String?,
      avatar: json['avatar'] as String?,
      status: (json['status'] as String?) ?? 'active',
      branchId: (json['branch_id'] as num?)?.toInt(),
      roles: rawRoles,
      primaryRole:
          (json['primary_role'] as String?) ??
          (rawRoles.isNotEmpty ? rawRoles.first : null),
      branch: branchJson is Map<String, dynamic>
          ? BranchSummary.fromJson(branchJson)
          : null,
      provider: providerJson is Map<String, dynamic>
          ? ProviderSummary.fromJson(providerJson)
          : null,
    );
  }

  bool hasRole(String role) => roles.contains(role);

  bool hasAnyRole(Iterable<String> allowedRoles) {
    return allowedRoles.any(roles.contains);
  }

  bool get isAdminGroup =>
      hasAnyRole(const ['Super Admin', 'Admin', 'Branch Manager']);

  bool get canAccessReception => hasAnyRole(
    const ['Super Admin', 'Admin', 'Branch Manager', 'Receptionist'],
  );

  bool get canAccessProvider =>
      hasAnyRole(const ['Super Admin', 'Admin', 'Service Provider']);

  String get displayRole => primaryRole ?? 'Customer';

  String get initials {
    final parts = name
        .trim()
        .split(RegExp(r'\s+'))
        .where((part) => part.isNotEmpty)
        .toList();
    if (parts.isEmpty) {
      return 'U';
    }
    if (parts.length == 1) {
      return parts.first.substring(0, 1).toUpperCase();
    }
    return (parts.first.substring(0, 1) + parts.last.substring(0, 1))
        .toUpperCase();
  }
}
