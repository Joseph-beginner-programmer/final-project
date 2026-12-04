<?php

namespace App\DTO\Purchasing;

class PurchaseInvoiceData
{
    /**
     * @param  array<int, string>  $unitPrices
     */
    public function __construct(
        public readonly string $invoiceNumber,
        public readonly string $invoiceDate,
        public readonly string $dueDate,
        public readonly string $taxRate,
        public readonly array $unitPrices,
        public readonly ?string $notes = null,
    ) {}
}
