<?php

namespace Database\Seeders;

use App\Models\DepartmentTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            ['ADM', 'Administration', 'management',
                'Hotel administration and management.'],

            ['OPS', 'Operations', 'management',
                'Coordination of daily hotel operations.'],

            ['FNB', 'Food & Beverage', 'operations',
                'Food and beverage service management.'],

            ['RES', 'Restaurant', 'operations',
                'Restaurant operations and customer service.'],

            ['KIT', 'Kitchen', 'operations',
                'Food preparation and kitchen management.'],

            ['BAR', 'Bar', 'operations',
                'Beverage preparation and bar management.'],

            ['FIN', 'Finance & Accounting', 'administration',
                'Financial transactions and accounting.'],

            ['HR', 'Human Resources', 'administration',
                'Employees, attendance, leave and payroll.'],

            ['PRC', 'Procurement', 'support',
                'Purchasing and supplier management.'],

            ['STR', 'Stores & Inventory', 'support',
                'Stock receiving, storage and distribution.'],

            ['IT', 'Information Technology', 'support',
                'Technology and information systems.'],

            ['SEC', 'Security', 'support',
                'Hotel security and safety operations.'],

            ['HKP', 'Housekeeping', 'operations',
                'Cleaning and housekeeping services.'],

            ['MNT', 'Maintenance', 'support',
                'Equipment and property maintenance.'],

            ['REC', 'Reception', 'operations',
                'Guest reception and front office services.'],

            ['SLS', 'Sales & Marketing', 'administration',
                'Sales, promotions and business development.'],
        ];

        foreach ($departments as $index => $department) {
            [$code, $name, $category, $description] = $department;

            DepartmentTemplate::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'slug' => Str::slug($name),
                    'category' => $category,
                    'description' => $description,
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ]
            );
        }
    }
}
