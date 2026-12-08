<?php

namespace Tests\Feature;

use App\Support\Phone;
use Tests\TestCase;

class PhoneTest extends TestCase
{
    public function test_phone_numbers_are_put_in_international_format(): void
    {
        $this->assertSame('+33612345678', Phone::normalize('6.12.34.56.78'));
        $this->assertSame('+33612345678', Phone::normalize('+33 (0)6 12 34 56 78'));
        $this->assertSame('+33612345678', Phone::normalize('0033 6 12 34 56 78'));
        $this->assertSame('+590690123456', Phone::normalize('0690 12 34 56')); // Guadeloupe
        $this->assertSame('+32470123456', Phone::normalize('+32 470 12 34 56'));
        $this->assertNull(Phone::normalize('06 12 34'));
        $this->assertNull(Phone::normalize(''));
    }
}
