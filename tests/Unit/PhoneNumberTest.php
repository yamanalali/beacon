<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public function test_normalizes_syrian_and_arabic_digit_forms(): void
    {
        $this->assertSame('944123456', PhoneNumber::normalize('0944123456'));
        $this->assertSame('944123456', PhoneNumber::normalize('+963 944 123 456'));
        $this->assertSame('944123456', PhoneNumber::normalize('00963944123456'));
        $this->assertSame('944123456', PhoneNumber::normalize('٠٩٤٤١٢٣٤٥٦'));
        $this->assertNull(PhoneNumber::normalize('123'));
    }
}
