<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CustomValidationRulesTest extends TestCase
{
    public function test_no_digits_rule_rejects_names_with_numbers(): void
    {
        $validator = Validator::make(
            ['name' => 'Budi123'],
            ['name' => ['required', 'no_digits']]
        );

        $this->assertTrue($validator->fails());
        $this->assertSame('name tidak boleh mengandung angka.', $validator->errors()->first('name'));
    }

    public function test_phone_number_chars_rule_rejects_letters(): void
    {
        $validator = Validator::make(
            ['phone_number' => '0812abc345'],
            ['phone_number' => ['required', 'phone_number_chars']]
        );

        $this->assertTrue($validator->fails());
        $this->assertSame('phone number hanya boleh berisi angka, spasi, dan simbol + - ( ).', $validator->errors()->first('phone_number'));
    }

    public function test_phone_number_chars_rule_allows_common_phone_symbols(): void
    {
        $validator = Validator::make(
            ['phone_number' => '+62 812-3456-7890'],
            ['phone_number' => ['required', 'phone_number_chars']]
        );

        $this->assertFalse($validator->fails());
    }

    public function test_phone_number_chars_rule_requires_at_least_one_digit(): void
    {
        $validator = Validator::make(
            ['phone_number' => '---'],
            ['phone_number' => ['required', 'phone_number_chars']]
        );

        $this->assertTrue($validator->fails());
    }
}
