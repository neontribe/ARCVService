<?php

namespace App\Http\Requests;

use App\Support\VoucherCode;
use App\Support\VoucherCodeRange;
use Illuminate\Foundation\Http\FormRequest;

class AdminNewVoucherRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        // Should be route protected.
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return  [
            // MUST be present, and exist in table
            'sponsor_id' => 'required|integer|exists:sponsors,id',
            // MUST be present, and a number string of 1 to 8 digits, zero padded by the user or not at all
            'start' => ['required', 'string', 'regex:' . VoucherCode::DIGITS_PATTERN],
            // MUST also be zero padded the same way as the start
            'end' => [
                'required',
                'string',
                'regex:' . VoucherCode::DIGITS_PATTERN,
                function ($attribute, $value, $fail) {
                    $this->checkPadding($value, $fail);
                },
            ],
            // MUST be greater/equal to start
            'end-serial' => 'ge_field:start'
        ];
    }

    /**
     * Fails when the end isn't zero padded like the start; malformed values are left to the other rules.
     *
     * @param mixed $end
     * @param callable $fail
     * @return void
     */
    private function checkPadding($end, $fail): void
    {
        $start = $this->input('start');
        foreach ([$start, $end] as $digits) {
            if (!is_string($digits) || preg_match(VoucherCode::DIGITS_PATTERN, $digits) !== 1) {
                return;
            }
        }
        if (!VoucherCodeRange::isConsistentlyPadded($start, $end)) {
            $fail('The end must be zero-padded the same way as the start.');
        }
    }

    // We need to pre-mangle before validating rules
    public function prepareForValidation()
    {
        // create integer versions to be checked
        $input = array_filter(
            $this->all(['start', 'end']),
            'strlen'
        );
        foreach ($input as $key => $value) {
            $input[$key . "-serial"] = intval($value);
        }
        $this->merge($input);
    }

    // Friendlier messages to reference computed fields to normal ones.
    public function messages()
    {
        return  [
            'end-serial.ge_field' => 'The end must be greater than or equal to start.'
        ];
    }
}
