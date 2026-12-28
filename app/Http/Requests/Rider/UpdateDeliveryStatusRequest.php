<?php

namespace App\Http\Requests\Rider;

use App\Enums\DeliveryAssignmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDeliveryStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('rider.deliveries.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                'string',
                Rule::in([
                    DeliveryAssignmentStatus::Accepted->value,
                    DeliveryAssignmentStatus::PickedUp->value,
                    DeliveryAssignmentStatus::InTransit->value,
                    DeliveryAssignmentStatus::Delivered->value,
                    DeliveryAssignmentStatus::Failed->value,
                ]),
            ],
            'failure_reason' => [
                'nullable',
                'string',
                'max:255',
                'required_if:status,'.DeliveryAssignmentStatus::Failed->value,
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
