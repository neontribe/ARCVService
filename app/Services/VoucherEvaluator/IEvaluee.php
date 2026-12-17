<?php

namespace App\Services\VoucherEvaluator;

/**
 * @method mixed getRelationValue(string $key)
 */
interface IEvaluee
{
    // Visitor pattern
    public function accept(AbstractEvaluator $visitorIn);
}