<?php

namespace App\Modules\ApartmentAmenity\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AmenityRequest extends FormRequest
{
    public const ICONS = 'Wifi,Car,ParkingSquare,CookingPot,Tv,Snowflake,Brush,WashingMachine,Plane,ShieldCheck,Fence,BedDouble,Coffee,Utensils,Refrigerator,Microwave,Wind,ShowerHead,Bath,KeyRound,Lock,Camera,Monitor,Dumbbell,Waves,Sun,Trees,Plug,Accessibility,Dog,Flame,Phone,ConciergeBell,House,Star,Armchair,Bus,ShoppingBag,Briefcase,Heart,Check';

    public function rules(): array
    {
        $group = $this->routeIs('amenities.groups.*');
        $table = $group ? 'amenity_groups' : 'apartment_amenities';
        $unique = Rule::unique($table, 'name')->where('hotel_id', $this->route('hotel')->id);
        if ($this->route('subject')) {
            $unique->ignore($this->route('subject'), 'public_id');
        }
        $rules = ['name' => ['required', 'string', 'max:120', $unique], 'description' => 'nullable|string|max:3000', 'display_order' => 'required|integer|min:0|max:999999', 'hotel_id' => 'prohibited', 'active' => 'prohibited'];
        if ($group) {
            return $rules;
        }

        return $rules + [
            'group_id' => 'required|ulid', 'icon' => ['required', Rule::in(explode(',', self::ICONS))],
            'featured' => 'required|boolean', 'published' => 'required|boolean', 'paid' => 'required|boolean',
            'price' => ['nullable', 'prohibited_if:paid,0', 'numeric', 'gt:0', $this->input('currency') === 'RWF' ? 'regex:/^\d{1,10}$/D' : 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
            'currency' => 'nullable|required_with:price|prohibited_if:paid,0|in:RWF,USD',
            'frequency' => 'nullable|prohibited_if:paid,0|in:once,per_use,per_hour,per_day,per_night,per_week,per_month,per_person,per_stay'];
    }
}
