<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\BranchSchedule;
use App\Models\ProviderSchedule;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Roles and Permissions
        $this->call(RoleAndPermissionSeeder::class);

        // 2. Global System Settings
        $defaultSettings = [
            'app_name' => ['value' => 'SlotWise Enterprise', 'type' => 'string', 'group' => 'general'],
            'booking_lead_time_minutes' => ['value' => '15', 'type' => 'integer', 'group' => 'booking'],
            'cancellation_cutoff_hours' => ['value' => '2', 'type' => 'integer', 'group' => 'booking'],
            'max_advance_booking_days' => ['value' => '30', 'type' => 'integer', 'group' => 'booking'],
            'enable_walk_ins' => ['value' => '1', 'type' => 'boolean', 'group' => 'queue'],
            'auto_call_next_token' => ['value' => '0', 'type' => 'boolean', 'group' => 'queue'],
        ];

        foreach ($defaultSettings as $key => $data) {
            Setting::set($key, $data['value'], $data['type'], $data['group']);
        }

        // 3. Branches
        $branch1 = Branch::create([
            'name' => 'Dhaka Central Facility',
            'code' => 'DHK-01',
            'email' => 'dhaka.central@slotwise.local',
            'phone' => '+880 1711 000001',
            'address' => 'Plot 42, Road 11, Banani C/A',
            'city' => 'Dhaka',
            'timezone' => 'Asia/Dhaka',
            'slot_interval_minutes' => 15,
            'is_active' => true,
        ]);

        $branch2 = Branch::create([
            'name' => 'Chittagong Port Center',
            'code' => 'CTG-01',
            'email' => 'ctg.port@slotwise.local',
            'phone' => '+880 1711 000002',
            'address' => 'Avenue 5, GEC Circle',
            'city' => 'Chittagong',
            'timezone' => 'Asia/Dhaka',
            'slot_interval_minutes' => 20,
            'is_active' => true,
        ]);

        // Branch 1 Weekly Schedules: Monday through Saturday 09:00 - 18:00 (Sunday closed)
        for ($day = 0; $day <= 6; $day++) {
            BranchSchedule::create([
                'branch_id' => $branch1->id,
                'day_of_week' => $day,
                'open_time' => '09:00:00',
                'close_time' => '18:00:00',
                'is_closed' => ($day === 0), // Sunday closed
            ]);

            BranchSchedule::create([
                'branch_id' => $branch2->id,
                'day_of_week' => $day,
                'open_time' => '09:00:00',
                'close_time' => '17:00:00',
                'is_closed' => ($day === 5), // Friday closed
            ]);
        }

        // 4. Services
        $serviceGeneral = Service::create([
            'name' => 'General Medical Consultation',
            'slug' => 'general-medical-consultation',
            'description' => 'Comprehensive primary care, vitals check, and prescription evaluation.',
            'duration_minutes' => 15,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 5,
            'price' => 500.00,
            'token_prefix' => 'G',
            'is_active' => true,
        ]);

        $serviceCardio = Service::create([
            'name' => 'Cardiology Specialist Consultation',
            'slug' => 'cardiology-specialist-consultation',
            'description' => 'Cardiac checkup, ECG review, and specialized cardiovascular guidance.',
            'duration_minutes' => 20,
            'buffer_before_minutes' => 5,
            'buffer_after_minutes' => 5,
            'price' => 1500.00,
            'token_prefix' => 'C',
            'is_active' => true,
        ]);

        $serviceDental = Service::create([
            'name' => 'Dental Checkup & Polishing',
            'slug' => 'dental-checkup-polishing',
            'description' => 'Oral hygiene exam, scaling, ultrasonic cleaning, and consultation.',
            'duration_minutes' => 30,
            'buffer_before_minutes' => 5,
            'buffer_after_minutes' => 10,
            'price' => 1200.00,
            'token_prefix' => 'D',
            'is_active' => true,
        ]);

        // Attach services to branches
        $branch1->services()->attach([
            $serviceGeneral->id => ['custom_price' => 500.00, 'is_active' => true],
            $serviceCardio->id => ['custom_price' => 1500.00, 'is_active' => true],
            $serviceDental->id => ['custom_price' => 1200.00, 'is_active' => true],
        ]);

        $branch2->services()->attach([
            $serviceGeneral->id => ['custom_price' => 450.00, 'is_active' => true],
            $serviceDental->id => ['custom_price' => 1100.00, 'is_active' => true],
        ]);

        // 5. Users & Roles
        // A. Super Admin
        $superAdmin = User::create([
            'name' => 'Global Super Admin',
            'email' => 'superadmin@slotwise.com',
            'phone' => '+880 1800 000001',
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);
        $superAdmin->assignRole('Super Admin');

        // B. Admin
        $admin = User::create([
            'name' => 'Operations Admin',
            'email' => 'admin@slotwise.com',
            'phone' => '+880 1800 000002',
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);
        $admin->assignRole('Admin');

        // C. Branch Manager (Dhaka Central)
        $manager = User::create([
            'name' => 'Dhaka Branch Manager',
            'email' => 'manager@slotwise.com',
            'phone' => '+880 1800 000003',
            'branch_id' => $branch1->id,
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);
        $manager->assignRole('Branch Manager');

        // D. Receptionist (Dhaka Central)
        $receptionist = User::create([
            'name' => 'Front Desk Receptionist',
            'email' => 'reception@slotwise.com',
            'phone' => '+880 1800 000004',
            'branch_id' => $branch1->id,
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);
        $receptionist->assignRole('Receptionist');

        // E. Service Provider 1: Dr. Robert Chen (Cardiologist)
        $doctor1User = User::create([
            'name' => 'Dr. Robert Chen, MD',
            'email' => 'doctor1@slotwise.com',
            'phone' => '+880 1800 000005',
            'branch_id' => $branch1->id,
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);
        $doctor1User->assignRole('Service Provider');

        $provider1 = ServiceProvider::create([
            'user_id' => $doctor1User->id,
            'specialization' => 'Cardiologist & Heart Specialist',
            'license_number' => 'BMDC-78451',
            'room_number' => 'Consultation Room 101',
            'bio' => 'Senior Cardiologist with 14 years of clinical experience in preventive and interventional cardiology.',
            'is_active' => true,
        ]);
        $provider1->branches()->attach($branch1->id, ['is_primary' => true]);
        $provider1->services()->attach([$serviceCardio->id, $serviceGeneral->id]);

        // Provider 1 Roster: Monday to Saturday 09:00 - 17:00, Break 13:00 - 14:00 (Sunday off)
        for ($day = 1; $day <= 6; $day++) {
            ProviderSchedule::create([
                'provider_id' => $provider1->id,
                'branch_id' => $branch1->id,
                'day_of_week' => $day,
                'start_time' => '09:00:00',
                'end_time' => '17:00:00',
                'break_start_time' => '13:00:00',
                'break_end_time' => '14:00:00',
                'is_available' => true,
            ]);
        }

        // F. Service Provider 2: Dr. Sarah Jenkins (General Physician & Dental)
        $doctor2User = User::create([
            'name' => 'Dr. Sarah Jenkins, MBBS, BDS',
            'email' => 'doctor2@slotwise.com',
            'phone' => '+880 1800 000006',
            'branch_id' => $branch1->id,
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);
        $doctor2User->assignRole('Service Provider');

        $provider2 = ServiceProvider::create([
            'user_id' => $doctor2User->id,
            'specialization' => 'General Medicine & Dental Surgery',
            'license_number' => 'BMDC-89302',
            'room_number' => 'Dental Suite 202',
            'bio' => 'Certified Dental Surgeon and General Practitioner focusing on comprehensive patient wellness.',
            'is_active' => true,
        ]);
        $provider2->branches()->attach($branch1->id, ['is_primary' => true]);
        $provider2->branches()->attach($branch2->id, ['is_primary' => false]);
        $provider2->services()->attach([$serviceGeneral->id, $serviceDental->id]);

        for ($day = 1; $day <= 6; $day++) {
            ProviderSchedule::create([
                'provider_id' => $provider2->id,
                'branch_id' => $branch1->id,
                'day_of_week' => $day,
                'start_time' => '10:00:00',
                'end_time' => '18:00:00',
                'break_start_time' => '13:30:00',
                'break_end_time' => '14:30:00',
                'is_available' => true,
            ]);
        }

        // Provider 2 visiting roster at Chittagong Port Center: Sat-Thu 09:00 - 17:00 (Friday off)
        foreach ([0, 1, 2, 3, 4, 6] as $day) {
            ProviderSchedule::create([
                'provider_id' => $provider2->id,
                'branch_id' => $branch2->id,
                'day_of_week' => $day,
                'start_time' => '09:00:00',
                'end_time' => '17:00:00',
                'break_start_time' => '13:00:00',
                'break_end_time' => '14:00:00',
                'is_available' => true,
            ]);
        }

        // G. Customer 1
        $customer1 = User::create([
            'name' => 'John Doe',
            'email' => 'customer@slotwise.com',
            'phone' => '+880 1911 111111',
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);
        $customer1->assignRole('Customer');

        // H. Customer 2
        $customer2 = User::create([
            'name' => 'Jane Smith',
            'email' => 'jane@slotwise.com',
            'phone' => '+880 1922 222222',
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);
        $customer2->assignRole('Customer');
    }
}
