<?php

namespace Tests\Unit\Views;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoucherHistoryEmailTest extends TestCase
{
    use RefreshDatabase;

    public function testVoucherHistoryTemplatesDescribeEmptyAndPopulatedReports(): void
    {
        foreach (['api.emails.voucher_history_email', 'api.emails.voucher_history_email_textonly'] as $template) {
            foreach ([null, '01-01-2024'] as $date) {
                $body = view($template, [
                    'user' => 'A user',
                    'trader' => 'A trader',
                    'date' => $date,
                    'max_date' => null,
                    'vouchers' => collect(),
                    'file' => '',
                ])->render();

                $this->assertStringContainsString('There are no voucher payment records', $body);
                $this->assertStringNotContainsString('The file includes payment records from', $body);
                if ($date) {
                    $this->assertStringContainsString($date, $body);
                }
            }

            $body = view($template, [
                'user' => 'A user',
                'trader' => 'A trader',
                'date' => '01-01-2024',
                'max_date' => '02-01-2024',
                'vouchers' => collect([1]),
                'file' => 'record',
            ])->render();

            $this->assertStringContainsString('The file includes payment records from', $body);
            $this->assertStringContainsString('02-01-2024', $body);
            $this->assertStringNotContainsString('There are no voucher payment records', $body);
        }
    }
}