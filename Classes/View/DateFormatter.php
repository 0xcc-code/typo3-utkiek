<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\View;

/**
 * Times of the API as readable text. Times without an offset are in the
 * time zone of the service.
 */
final class DateFormatter
{
    public const SERVICE_ZONE = 'Europe/Berlin';

    public function __construct(private readonly bool $german) {}

    /**
     * Turns a time from the API into a timestamp.
     */
    public static function timestamp(mixed $value): ?int
    {
        if (!is_string($value) || $value === '' || strlen($value) > 40) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone(self::SERVICE_ZONE)))->getTimestamp();
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Date and time in the time zone of this installation.
     *
     * @param mixed $value ISO date and time from the API, or a timestamp
     * @return string Empty if there is no time
     */
    public function datetime(mixed $value): string
    {
        $timestamp = is_int($value) ? $value : self::timestamp($value);
        if ($timestamp === null || $timestamp <= 0) {
            return '';
        }
        return $this->format($timestamp, $this->dateFormat() . ' ' . $this->timeFormat(), date_default_timezone_get());
    }

    /**
     * A day from the API (ISO date).
     *
     * @return string Empty if there is no date
     */
    public function date(mixed $value): string
    {
        $timestamp = self::timestamp($value);
        if ($timestamp === null) {
            return '';
        }
        return $this->format($timestamp, $this->dateFormat(), self::SERVICE_ZONE);
    }

    private function format(int $timestamp, string $format, string $zone): string
    {
        try {
            $timeZone = new \DateTimeZone($zone);
        } catch (\Exception) {
            $timeZone = new \DateTimeZone('UTC');
        }
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($timeZone)->format($format);
    }

    private function dateFormat(): string
    {
        if ($this->german) {
            return 'd.m.Y';
        }
        $format = $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] ?? '';
        return is_string($format) && $format !== '' ? $format : 'Y-m-d';
    }

    private function timeFormat(): string
    {
        $format = $GLOBALS['TYPO3_CONF_VARS']['SYS']['hhmm'] ?? '';
        return is_string($format) && $format !== '' ? $format : 'H:i';
    }
}
