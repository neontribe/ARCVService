<?php

namespace App\Providers;

use App\Support\VoucherCode;
use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Validator;

class CustomValidationProvider extends ServiceProvider
{
    /**
     * Bootstrap the application services.
     *
     * @return void
     */
    public function boot(): void
    {
        // Custom ARC form validation rules - Incidentally, Laravel 5.5 has a much better system than this...

        /**
         * Is the supplied numeric field greater than the target numeric field
         */
        Validator::extend('ge_field', static function ($attribute, $value, $parameters, $validator) {
            $data = $validator->getData();
            $ref_field = $parameters[0];
            $ref_value = $data[$ref_field];
            // Really simple integer validator.
            return $value >= $ref_value;
        });

        Validator::replacer('ge_field', static function ($message, $attribute, $rule, $parameters) {
            return str_replace(':field', $parameters[0], $message);
        });

        /**
         * Is the supplied voucher code value greater than the target voucher code value
         */
        Validator::extend('codeGreaterThan', static function ($attribute, $value, $parameters, $validator) {
            $codes = self::parseCodePair($value, $parameters, $validator);
            // Unparseable is a "Nope"!
            return $codes !== null && $codes[0]->number() > $codes[1]->number();
        });

        Validator::replacer('codeGreaterThan', static function ($message, $attribute, $rule, $parameters) {
            return str_replace(':other', $parameters[0], $message);
        });

        /**
         * Is the supplied voucher code value greater than the target voucher code value
         */
        Validator::extend('codeGreaterOrEqual', static function ($attribute, $value, $parameters, $validator) {
            $codes = self::parseCodePair($value, $parameters, $validator);
            // Unparseable is a "Nope"!
            return $codes !== null && $codes[0]->number() >= $codes[1]->number();
        });

        Validator::replacer('codeGreaterOrEqual', static function ($message, $attribute, $rule, $parameters) {
            return str_replace(':other', $parameters[0], $message);
        });


        /**
         * Is the supplied voucher value the same sponsor as the target value
         */
        Validator::extend('sameSponsor', static function ($attribute, $value, $parameters, $validator) {
            $codes = self::parseCodePair($value, $parameters, $validator);
            return $codes !== null && $codes[0]->shortcode === $codes[1]->shortcode;
        });

        Validator::replacer('sameSponsor', static function ($message, $attribute, $rule, $parameters) {
            return str_replace(':other', $parameters[0], $message);
        });
    }

    /**
     * Parses the voucher code under validation, and the one in the field the rule points at.
     *
     * @param string $value
     * @param array $parameters
     * @param \Illuminate\Validation\Validator $validator
     * @return VoucherCode[]|null the pair, or null if either can't be parsed.
     */
    private static function parseCodePair($value, $parameters, $validator): ?array
    {
        $code = VoucherCode::tryParse($value);

        // Grab the content of the parameter we pass the rule in a roundabout fashion
        $otherValue = Arr::get(
            $validator->getData(),
            $parameters[0]
        );

        if (empty($otherValue)) {
            return null;
        }
        $other = VoucherCode::tryParse($otherValue);

        return ($code !== null && $other !== null)
            ? [$code, $other]
            : null;
    }

    /**
     * Register the application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }
}
