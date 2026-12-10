<?php

namespace App\Http\Requests\Api;

use App\Models\Branch;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $branchId = $this->integer('branch_id');
        $timezone = ($branchId > 0
            ? Branch::query()->where('id', $branchId)->value('timezone')
            : null) ?? config('app.timezone');
        $branchToday = Carbon::now($timezone)->toDateString();

        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'provider_id' => ['nullable', 'integer', 'exists:service_providers,id'],
            'appointment_date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$branchToday}"],
            'start_time' => ['required', 'string'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['required', 'string', 'max:30'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
