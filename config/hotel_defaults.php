<?php

return [

    'general' => [
        'currency' => 'RWF',
        'timezone' => 'Africa/Kigali',
        'language' => 'en',
        'date_format' => 'd/m/Y',
        'time_format' => 'H:i',
    ],

    'restaurant' => [
        'qr_ordering_enabled' => true,
        'call_waiter_enabled' => true,
        'payment_request_enabled' => true,
        'order_cancellation_enabled' => true,
        'waiter_approval_required' => true,
        'automatic_waiter_assignment' => false,
        'customer_session_minutes' => 180,
        'waiter_response_seconds' => 60,
        'allow_order_notes' => true,
        'allow_customer_feedback' => true,
    ],

    'kitchen' => [
        'acceptance_required' => true,
        'preparation_eta_required' => true,
        'default_preparation_minutes' => 30,
        'notify_waiter_when_ready' => true,
        'notify_customer_when_ready' => true,
        'allow_rejection' => true,
        'rejection_reason_required' => true,
    ],

    'bar' => [
        'acceptance_required' => true,
        'preparation_eta_required' => true,
        'default_preparation_minutes' => 10,
        'notify_waiter_when_ready' => true,
        'notify_customer_when_ready' => true,
        'allow_rejection' => true,
        'rejection_reason_required' => true,
    ],

    'notifications' => [
        'enabled' => true,
        'voice_alerts_enabled' => true,
        'sound_alerts_enabled' => true,
        'voice_volume' => 80,
        'escalation_enabled' => true,
        'escalation_seconds' => 120,
        'repeat_alert_seconds' => 30,
        'push_notifications_enabled' => false,
    ],

    'billing' => [
        'tax_enabled' => false,
        'tax_percentage' => 0,
        'prices_include_tax' => true,
        'service_charge_enabled' => false,
        'service_charge_percentage' => 0,
        'discount_enabled' => true,
        'discount_approval_required' => true,
        'receipt_prefix' => 'REC',
        'invoice_prefix' => 'INV',
    ],

    'payments' => [
        'cash_enabled' => true,
        'mobile_money_enabled' => false,
        'card_enabled' => false,
        'bank_transfer_enabled' => false,
        'split_payment_enabled' => true,
        'partial_payment_enabled' => false,
        'payment_verification_required' => true,
        'refund_approval_required' => true,
    ],

    'inventory' => [
        'automatic_consumption_enabled' => true,
        'allow_negative_stock' => false,
        'low_stock_alerts_enabled' => true,
        'expiry_alerts_enabled' => true,
        'expiry_alert_days' => 7,
        'stock_adjustment_approval_required' => true,
        'waste_approval_required' => true,
        'costing_method' => 'weighted_average',
    ],

    'hr' => [
        'standard_working_hours' => null,
        'working_days_per_week' => null,
        'attendance_required' => true,
        'overtime_enabled' => false,
        'overtime_approval_required' => true,
        'leave_approval_required' => true,
        'late_arrival_grace_minutes' => 5,
    ],

    'payroll' => [
        'enabled' => false,
        'salary_frequency' => 'monthly',
        'salary_payment_day' => null,
        'payroll_approval_required' => true,
        'automatic_deductions_enabled' => false,
        'payslip_enabled' => true,
    ],

    'security' => [
        'session_timeout_minutes' => 720,
        'password_minimum_length' => 12,
        'force_initial_password_change' => true,
        'login_activity_enabled' => true,
    ],

    'branding' => [
        'primary_color' => '#16334E',
        'secondary_color' => '#0F766E',
        'receipt_footer' => 'Thank you for visiting us.',
        'show_logo_on_receipts' => true,
    ],

];
