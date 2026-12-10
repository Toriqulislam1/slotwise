import 'package:flutter/material.dart';

import '../../models/booking_models.dart';
import '../../models/queue_models.dart';
import '../../models/user_model.dart';
import '../../services/api_client.dart';
import '../../services/customer_service.dart';

class BookingWizardScreen extends StatefulWidget {
  const BookingWizardScreen({
    super.key,
    required this.customerService,
    required this.currentUser,
    required this.onBookingSuccess,
    required this.onBackToAppointments,
  });

  final CustomerService customerService;
  final UserModel currentUser;
  final ValueChanged<AppointmentItem> onBookingSuccess;
  final VoidCallback onBackToAppointments;

  @override
  State<BookingWizardScreen> createState() => _BookingWizardScreenState();
}

class _BookingWizardScreenState extends State<BookingWizardScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _nameController;
  late final TextEditingController _phoneController;
  late final TextEditingController _emailController;
  final _notesController = TextEditingController();

  BookingOptionsData? _options;
  bool _isLoadingOptions = true;
  String? _optionsError;

  int? _selectedBranchId;
  int? _selectedServiceId;
  int? _selectedProviderId;
  DateTime _selectedDate = DateTime.now();

  SlotsResponse? _slotsResponse;
  bool _isLoadingSlots = false;
  String? _slotsError;
  TimeSlotItem? _selectedSlot;

  bool _isSubmitting = false;
  String? _submitError;

  @override
  void initState() {
    super.initState();
    _nameController = TextEditingController(text: widget.currentUser.name);
    _phoneController = TextEditingController(
      text: widget.currentUser.phone ?? '',
    );
    _emailController = TextEditingController(text: widget.currentUser.email);
    _loadOptions();
  }

  @override
  void dispose() {
    _nameController.dispose();
    _phoneController.dispose();
    _emailController.dispose();
    _notesController.dispose();
    super.dispose();
  }

  String _formatDateIso(DateTime date) {
    final y = date.year.toString().padLeft(4, '0');
    final m = date.month.toString().padLeft(2, '0');
    final d = date.day.toString().padLeft(2, '0');
    return '$y-$m-$d';
  }

  List<ServiceOption> _servicesForBranch(int? branchId) {
    final options = _options;
    if (options == null) {
      return const [];
    }
    if (branchId == null) {
      return options.services;
    }
    final branch = options.branches.cast<BranchOption?>().firstWhere(
      (b) => b?.id == branchId,
      orElse: () => null,
    );
    if (branch == null || branch.serviceIds.isEmpty) {
      return options.services;
    }
    return options.services
        .where((s) => branch.serviceIds.contains(s.id))
        .toList();
  }

  List<ServiceOption> get _filteredServices =>
      _servicesForBranch(_selectedBranchId);

  List<ProviderOption> get _filteredProviders {
    final options = _options;
    if (options == null) {
      return const [];
    }
    return options.providers.where((provider) {
      final matchesBranch =
          _selectedBranchId == null ||
          provider.branchIds.isEmpty ||
          provider.branchIds.contains(_selectedBranchId);
      final matchesService =
          _selectedServiceId == null ||
          provider.serviceIds.isEmpty ||
          provider.serviceIds.contains(_selectedServiceId);
      return matchesBranch && matchesService;
    }).toList();
  }

  Future<void> _loadOptions() async {
    setState(() {
      _isLoadingOptions = true;
      _optionsError = null;
    });

    try {
      final options = await widget.customerService.fetchBookingOptions();
      if (!mounted) {
        return;
      }

      int? defaultBranchId;
      int? defaultServiceId;
      if (options.branches.isNotEmpty) {
        defaultBranchId = options.branches.first.id;
        final branchServiceIds = options.branches.first.serviceIds;
        final branchServices = branchServiceIds.isEmpty
            ? options.services
            : options.services
                  .where((s) => branchServiceIds.contains(s.id))
                  .toList();
        if (branchServices.isNotEmpty) {
          defaultServiceId = branchServices.first.id;
        }
      }

      setState(() {
        _options = options;
        _selectedBranchId = defaultBranchId;
        _selectedServiceId = defaultServiceId;
        _selectedProviderId = null;
        _isLoadingOptions = false;
      });

      if (defaultBranchId != null && defaultServiceId != null) {
        await _fetchSlots();
      }
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _optionsError = e.message;
        _isLoadingOptions = false;
      });
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() {
        _optionsError = 'Unable to load branches and services.';
        _isLoadingOptions = false;
      });
    }
  }

  Future<void> _fetchSlots() async {
    if (_selectedBranchId == null || _selectedServiceId == null) {
      setState(() {
        _slotsResponse = null;
        _selectedSlot = null;
        _slotsError = null;
      });
      return;
    }

    setState(() {
      _isLoadingSlots = true;
      _slotsError = null;
      _selectedSlot = null;
    });

    try {
      final result = await widget.customerService.fetchSlots(
        branchId: _selectedBranchId!,
        serviceId: _selectedServiceId!,
        date: _formatDateIso(_selectedDate),
        providerId: _selectedProviderId,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _slotsResponse = result;
        _isLoadingSlots = false;
      });
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _slotsError = e.message;
        _isLoadingSlots = false;
      });
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() {
        _slotsError = 'Failed to load dynamic slots. Please retry.';
        _isLoadingSlots = false;
      });
    }
  }

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final picked = await showDatePicker(
      context: context,
      initialDate: _selectedDate.isBefore(today) ? today : _selectedDate,
      firstDate: today,
      lastDate: today.add(const Duration(days: 30)),
    );

    if (picked != null && mounted) {
      setState(() {
        _selectedDate = picked;
      });
      await _fetchSlots();
    }
  }

  Future<void> _submitBooking() async {
    setState(() {
      _submitError = null;
    });

    if (!_formKey.currentState!.validate()) {
      return;
    }

    if (_selectedBranchId == null ||
        _selectedServiceId == null ||
        _selectedSlot == null) {
      setState(() {
        _submitError = 'Please select a branch, service, and available time slot.';
      });
      return;
    }

    setState(() {
      _isSubmitting = true;
    });

    try {
      final appointment = await widget.customerService.bookAppointment(
        branchId: _selectedBranchId!,
        serviceId: _selectedServiceId!,
        providerId: _selectedProviderId,
        appointmentDate: _formatDateIso(_selectedDate),
        startTime: _selectedSlot!.startTime,
        customerName: _nameController.text,
        customerPhone: _phoneController.text,
        customerEmail: _emailController.text,
        notes: _notesController.text,
      );

      if (!mounted) {
        return;
      }

      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            'Appointment booked! Reference: ${appointment.referenceCode}',
          ),
        ),
      );
      widget.onBookingSuccess(appointment);
    } on ApiException catch (e) {
      if (!mounted) {
        return;
      }
      setState(() {
        _submitError = e.message;
        _isSubmitting = false;
      });
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() {
        _submitError = 'Unable to book appointment. Please try again.';
        _isSubmitting = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    if (_isLoadingOptions) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_optionsError != null || _options == null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(_optionsError ?? 'Failed to load booking options.'),
              const SizedBox(height: 12),
              FilledButton.icon(
                onPressed: _loadOptions,
                icon: const Icon(Icons.refresh_rounded),
                label: const Text('Retry'),
              ),
            ],
          ),
        ),
      );
    }

    final branches = _options!.branches;
    final services = _filteredServices;
    final providers = _filteredProviders;
    final screenWidth = MediaQuery.sizeOf(context).width;
    final isMobile = screenWidth < 600;

    return SingleChildScrollView(
      padding: EdgeInsets.all(isMobile ? 16 : 24),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 960),
          child: Card(
            child: Padding(
              padding: EdgeInsets.all(isMobile ? 18 : 28),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: 12,
                      runSpacing: 10,
                      children: [
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Appointment Booking Wizard',
                              style: theme.textTheme.headlineSmall?.copyWith(
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            const SizedBox(height: 2),
                            const Text(
                              'Select your preferred facility, doctor, and real-time available slot',
                              style: TextStyle(color: Color(0xFF64748B)),
                            ),
                          ],
                        ),
                        OutlinedButton.icon(
                          onPressed: widget.onBackToAppointments,
                          icon: const Icon(Icons.arrow_back_rounded, size: 18),
                          label: const Text('Back to My Appointments'),
                        ),
                      ],
                    ),
                    const Divider(height: 32),
                    if (_submitError != null) ...[
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFEF2F2),
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: const Color(0xFFFECACA)),
                        ),
                        child: Text(
                          _submitError!,
                          style: const TextStyle(color: Color(0xFFB91C1C)),
                        ),
                      ),
                      const SizedBox(height: 16),
                    ],
                    LayoutBuilder(
                      builder: (context, constraints) {
                        final twoCols = constraints.maxWidth >= 680;
                        final fieldWidth = twoCols
                            ? (constraints.maxWidth - 20) / 2
                            : constraints.maxWidth;

                        return Wrap(
                          spacing: 20,
                          runSpacing: 16,
                          children: [
                            SizedBox(
                              width: fieldWidth,
                              child: DropdownButtonFormField<int>(
                                key: ValueKey('branch_$_selectedBranchId'),
                                initialValue: _selectedBranchId,
                                isExpanded: true,
                                decoration: const InputDecoration(
                                  labelText: '1. Select Branch / Facility',
                                  prefixIcon: Icon(Icons.location_on_outlined),
                                ),
                                items: branches.map((b) {
                                  return DropdownMenuItem<int>(
                                    value: b.id,
                                    child: Text(
                                      b.city != null
                                          ? '${b.name} (${b.city})'
                                          : b.name,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  );
                                }).toList(),
                                onChanged: (value) {
                                  final nextServices = _servicesForBranch(
                                    value,
                                  );
                                  final keepsService = nextServices.any(
                                    (s) => s.id == _selectedServiceId,
                                  );
                                  setState(() {
                                    _selectedBranchId = value;
                                    _selectedServiceId = keepsService
                                        ? _selectedServiceId
                                        : (nextServices.isNotEmpty
                                              ? nextServices.first.id
                                              : null);
                                    _selectedProviderId = null;
                                  });
                                  _fetchSlots();
                                },
                                validator: (v) =>
                                    v == null ? 'Select a branch.' : null,
                              ),
                            ),
                            SizedBox(
                              width: fieldWidth,
                              child: DropdownButtonFormField<int>(
                                key: ValueKey(
                                  'service_${_selectedBranchId}_$_selectedServiceId',
                                ),
                                initialValue:
                                    services.any(
                                      (s) => s.id == _selectedServiceId,
                                    )
                                    ? _selectedServiceId
                                    : null,
                                isExpanded: true,
                                decoration: const InputDecoration(
                                  labelText: '2. Select Service',
                                  prefixIcon: Icon(
                                    Icons.medical_information_outlined,
                                  ),
                                ),
                                items: services.map((s) {
                                  return DropdownMenuItem<int>(
                                    value: s.id,
                                    child: Text(
                                      '${s.name} — ${s.durationMinutes}m (৳${s.price.toStringAsFixed(0)})',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  );
                                }).toList(),
                                onChanged: (value) {
                                  setState(() {
                                    _selectedServiceId = value;
                                    _selectedProviderId = null;
                                  });
                                  _fetchSlots();
                                },
                                validator: (v) =>
                                    v == null ? 'Select a service.' : null,
                              ),
                            ),
                            SizedBox(
                              width: fieldWidth,
                              child: DropdownButtonFormField<int?>(
                                key: ValueKey(
                                  'provider_${_selectedBranchId}_${_selectedServiceId}_$_selectedProviderId',
                                ),
                                initialValue:
                                    providers.any(
                                      (p) => p.id == _selectedProviderId,
                                    )
                                    ? _selectedProviderId
                                    : null,
                                isExpanded: true,
                                decoration: const InputDecoration(
                                  labelText: '3. Specialist / Doctor (Optional)',
                                  prefixIcon: Icon(Icons.person_search_outlined),
                                ),
                                items: [
                                  const DropdownMenuItem<int?>(
                                    value: null,
                                    child: Text(
                                      'Any Available Specialist',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  ),
                                  ...providers.map((p) {
                                    return DropdownMenuItem<int?>(
                                      value: p.id,
                                      child: Text(
                                        p.specialization != null
                                            ? '${p.name} (${p.specialization})'
                                            : p.name,
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                      ),
                                    );
                                  }),
                                ],
                                onChanged: (value) {
                                  setState(() {
                                    _selectedProviderId = value;
                                  });
                                  _fetchSlots();
                                },
                              ),
                            ),
                            SizedBox(
                              width: fieldWidth,
                              child: InkWell(
                                onTap: _pickDate,
                                borderRadius: BorderRadius.circular(10),
                                child: InputDecorator(
                                  decoration: const InputDecoration(
                                    labelText: '4. Appointment Date',
                                    prefixIcon: Icon(
                                      Icons.calendar_today_rounded,
                                    ),
                                    suffixIcon: Icon(Icons.edit_calendar),
                                  ),
                                  child: Text(_formatDateIso(_selectedDate)),
                                ),
                              ),
                            ),
                          ],
                        );
                      },
                    ),
                    const Divider(height: 36),
                    Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: 12,
                      runSpacing: 8,
                      children: [
                        Text(
                          '5. Available Dynamic Slots',
                          style: theme.textTheme.titleMedium?.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        OutlinedButton.icon(
                          onPressed:
                              (_selectedBranchId != null &&
                                  _selectedServiceId != null &&
                                  !_isLoadingSlots)
                              ? _fetchSlots
                              : null,
                          icon: const Icon(Icons.refresh_rounded, size: 16),
                          label: const Text('Refresh Slots'),
                        ),
                      ],
                    ),
                    const SizedBox(height: 14),
                    _buildSlotsArea(),
                    const Divider(height: 36),
                    Text(
                      '6. Patient Information',
                      style: theme.textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 14),
                    LayoutBuilder(
                      builder: (context, constraints) {
                        final wide = constraints.maxWidth >= 680;
                        final w = wide
                            ? (constraints.maxWidth - 32) / 3
                            : constraints.maxWidth;

                        return Wrap(
                          spacing: 16,
                          runSpacing: 14,
                          children: [
                            SizedBox(
                              width: w,
                              child: TextFormField(
                                controller: _nameController,
                                decoration: const InputDecoration(
                                  labelText: 'Patient Name',
                                ),
                                validator: (v) =>
                                    (v == null || v.trim().isEmpty)
                                    ? 'Required'
                                    : null,
                              ),
                            ),
                            SizedBox(
                              width: w,
                              child: TextFormField(
                                controller: _phoneController,
                                decoration: const InputDecoration(
                                  labelText: 'Contact Phone',
                                ),
                                validator: (v) =>
                                    (v == null || v.trim().isEmpty)
                                    ? 'Required'
                                    : null,
                              ),
                            ),
                            SizedBox(
                              width: w,
                              child: TextFormField(
                                controller: _emailController,
                                keyboardType: TextInputType.emailAddress,
                                decoration: const InputDecoration(
                                  labelText: 'Email Address (Optional)',
                                ),
                              ),
                            ),
                          ],
                        );
                      },
                    ),
                    const SizedBox(height: 14),
                    TextFormField(
                      controller: _notesController,
                      maxLines: 2,
                      decoration: const InputDecoration(
                        labelText: 'Notes / Chief Complaint (Optional)',
                        hintText:
                            'Briefly describe your symptoms or visit purpose...',
                      ),
                    ),
                    const SizedBox(height: 24),
                    Align(
                      alignment: Alignment.centerRight,
                      child: FilledButton.icon(
                        onPressed: (_selectedSlot == null || _isSubmitting)
                            ? null
                            : _submitBooking,
                        style: FilledButton.styleFrom(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 28,
                            vertical: 16,
                          ),
                        ),
                        icon: _isSubmitting
                            ? const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: Colors.white,
                                ),
                              )
                            : const Icon(Icons.check_circle_outline_rounded),
                        label: const Text('Confirm Appointment'),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildSlotsArea() {
    if (_selectedBranchId == null || _selectedServiceId == null) {
      return Container(
        padding: const EdgeInsets.all(24),
        decoration: BoxDecoration(
          color: const Color(0xFFF8FAFC),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: const Column(
          children: [
            Icon(Icons.schedule_rounded, size: 32, color: Color(0xFF94A3B8)),
            SizedBox(height: 8),
            Text(
              'Select a branch, service, and date to load real-time available slots.',
              textAlign: TextAlign.center,
              style: TextStyle(color: Color(0xFF64748B)),
            ),
          ],
        ),
      );
    }

    if (_isLoadingSlots) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 28),
        child: Center(
          child: Column(
            children: [
              CircularProgressIndicator(),
              SizedBox(height: 10),
              Text(
                'Computing real-time specialist availability...',
                style: TextStyle(color: Color(0xFF64748B), fontSize: 13),
              ),
            ],
          ),
        ),
      );
    }

    if (_slotsError != null) {
      return Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: const Color(0xFFFEF2F2),
          borderRadius: BorderRadius.circular(10),
          border: Border.all(color: const Color(0xFFFECACA)),
        ),
        child: Text(
          _slotsError!,
          style: const TextStyle(color: Color(0xFFB91C1C)),
        ),
      );
    }

    final response = _slotsResponse;
    if (response == null || response.slots.isEmpty) {
      return Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: const Color(0xFFFFFBEB),
          borderRadius: BorderRadius.circular(10),
          border: Border.all(color: const Color(0xFFFDE68A)),
        ),
        child: Wrap(
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: 12,
          runSpacing: 10,
          children: [
            ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 560),
              child: Text(
                response?.message ?? 'No available slots found for this date.',
                style: const TextStyle(color: Color(0xFF92400E)),
              ),
            ),
            OutlinedButton.icon(
              onPressed: () {
                setState(() {
                  _selectedDate = _selectedDate.add(const Duration(days: 1));
                });
                _fetchSlots();
              },
              icon: const Icon(Icons.navigate_next_rounded, size: 18),
              label: const Text('Try Next Day'),
            ),
          ],
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(
          spacing: 10,
          runSpacing: 10,
          children: response.slots.map((slot) {
            final isSelected = _selectedSlot?.startTime == slot.startTime;
            return ChoiceChip(
              label: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    slot.formattedStart,
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                  Text(
                    slot.available ? 'Available' : 'Booked',
                    style: const TextStyle(fontSize: 11),
                  ),
                ],
              ),
              selected: isSelected,
              onSelected: slot.available
                  ? (_) {
                      setState(() {
                        _selectedSlot = slot;
                      });
                    }
                  : null,
            );
          }).toList(),
        ),
        if (_selectedSlot != null) ...[
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            decoration: BoxDecoration(
              color: const Color(0xFFF0F9FF),
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: const Color(0xFFBAE6FD)),
            ),
            child: Row(
              children: [
                const Icon(
                  Icons.check_circle_rounded,
                  color: Color(0xFF0284C7),
                  size: 18,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Selected Time: ${response.date} at '
                    '${_selectedSlot!.formattedStart} - ${_selectedSlot!.formattedEnd}',
                    style: const TextStyle(
                      color: Color(0xFF0369A1),
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ],
    );
  }
}
