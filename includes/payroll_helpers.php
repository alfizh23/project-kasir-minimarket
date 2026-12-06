<?php
require_once __DIR__ . '/functions.php';

function minutes_to_duration(int $minutes): string
{
    return intdiv(max(0, $minutes), 60) . ' jam ' . (max(0, $minutes) % 60) . ' menit';
}

function payroll_period_label(array $period): string
{
    return indonesian_month_name((int) $period['period_month']) . ' ' . (int) $period['period_year'];
}

function payroll_status_text(string $status): string
{
    return match ($status) {
        'draft' => 'Draft',
        'calculated' => 'Sudah dihitung',
        'reviewed' => 'Sudah diperiksa',
        'approved' => 'Disetujui',
        'paid' => 'Sudah dibayar',
        'closed' => 'Ditutup',
        default => ucfirst(str_replace('_', ' ', $status)),
    };
}

function payroll_component_amount(string $calculationType, float $configuredAmount, float $baseSalary): float
{
    if ($calculationType === 'percentage') {
        return round($baseSalary * ($configuredAmount / 100), 2);
    }

    return round($configuredAmount, 2);
}

function payroll_can_edit(): bool
{
    return in_array(current_user()['role'] ?? '', ['super_admin', 'hr'], true);
}

function payroll_can_review(): bool
{
    return in_array(current_user()['role'] ?? '', ['super_admin', 'finance'], true);
}

function payroll_user_id(): ?int
{
    $id = current_user()['id'] ?? null;
    return $id !== null ? (int) $id : null;
}

function payroll_period_is_editable(array $period): bool
{
    return in_array($period['status'], ['draft', 'calculated'], true);
}
