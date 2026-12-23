<?php

namespace App\Http\Resources\Doctors;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorResource extends JsonResource
{
    private bool $showContact = true;

    /** Leaves out the doctor's own email address and number, which patients are not given. */
    public function withoutContact(bool $hide = true): static
    {
        $this->showContact = ! $hide;

        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'user_id'             => $this->user_id,
            'uuid'                => $this->uuid,
            'name'                => $this->user?->name,
            'FirstName'           => $this->user?->first_name,
            'LastName'            => $this->user?->last_name,
            'email'               => $this->showContact ? $this->user?->email : null,
            'status'              => $this->active,
            'mobile'              => $this->showContact ? $this->phone : null,
            'isActive'            => $this->isActive,
            'registration_no'     => $this->registration_no,
            'gender'              => $this->gender,
            'dob'                 => $this->dob,
            'specialization'      => $this->specialization,
            'working_institute'   => $this->working_institute,
            'designation'         => $this->designation,
            'qualification'       => $this->qualification,
            'experience_years'    => $this->experience_years,
            'bio'                 => $this->bio,
            'social'              => $this->social,
            'featured'            => $this->featured,
            'educations'          => $this->educations,
            'experiences'         => $this->experiences,
            'profile_image'       => $this->user?->profileImage ? $this->user?->profileImage?->path : null,
            'doctorreviews'       => $this->user?->reviews,
            'average_rating'      => $this->user?->average_rating,
            'review_count'        => $this->user?->review_count,
            'rating_distribution' => $this->user?->rating_distribution,
        ];
    }
}
