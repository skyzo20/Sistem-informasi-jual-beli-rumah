<?php
declare(strict_types=1);

function required_text(array $input, string $key, int $maxLength, string $label): string
{
    $rawValue = $input[$key] ?? '';
    if (!is_string($rawValue)) {
        throw new HttpException(422, $label . ' harus berupa teks.', ['field' => $key]);
    }
    $value = trim($rawValue);
    if ($value === '') {
        throw new HttpException(422, $label . ' wajib diisi.', ['field' => $key]);
    }
    if (mb_strlen($value) > $maxLength) {
        throw new HttpException(422, $label . ' maksimal ' . $maxLength . ' karakter.', ['field' => $key]);
    }
    return $value;
}

function optional_text(array $input, string $key, int $maxLength, string $label): string
{
    $rawValue = $input[$key] ?? '';
    if (!is_string($rawValue)) {
        throw new HttpException(422, $label . ' harus berupa teks.', ['field' => $key]);
    }
    $value = trim($rawValue);
    if (mb_strlen($value) > $maxLength) {
        throw new HttpException(422, $label . ' maksimal ' . $maxLength . ' karakter.', ['field' => $key]);
    }
    return $value;
}

function enum_value(array $input, string $key, array $allowed, string $label, string $default): string
{
    $value = $input[$key] ?? $default;
    if (!is_string($value) || !in_array($value, $allowed, true)) {
        throw new HttpException(422, $label . ' tidak valid.', ['field' => $key]);
    }
    return $value;
}

function optional_date(array $input, string $key, string $label): ?string
{
    $rawValue = $input[$key] ?? '';
    if (!is_string($rawValue)) {
        throw new HttpException(422, $label . ' tidak valid.', ['field' => $key]);
    }
    $value = trim($rawValue);
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $value) {
        throw new HttpException(422, $label . ' harus menggunakan format YYYY-MM-DD.', ['field' => $key]);
    }
    return $value;
}

function positive_id(array $input, string $key, string $label, bool $nullable = false): ?int
{
    $value = $input[$key] ?? null;
    if ($nullable && ($value === null || $value === '')) {
        return null;
    }
    $validated = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($validated === false) {
        throw new HttpException(422, $label . ' tidak valid.', ['field' => $key]);
    }
    return $validated;
}

function email_value(array $input, string $key = 'email'): string
{
    $email = required_text($input, $key, 254, 'Email');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new HttpException(422, 'Alamat email tidak valid.', ['field' => $key]);
    }
    return $email;
}
