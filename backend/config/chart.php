<?php

declare(strict_types=1);

return [
    'accounts' => [
        ['code' => '1000', 'name' => 'Cash', 'type' => 'asset'],
        ['code' => '1010', 'name' => 'Bank', 'type' => 'asset'],
        ['code' => '1020', 'name' => 'POS Settlement', 'type' => 'asset'],
        ['code' => '1100', 'name' => 'Accounts Receivable', 'type' => 'asset'],
        ['code' => '1200', 'name' => 'Inventory', 'type' => 'asset'],
        ['code' => '2000', 'name' => 'Accounts Payable', 'type' => 'liability'],
        ['code' => '2100', 'name' => 'Customer Deposits', 'type' => 'liability'],
        ['code' => '3000', 'name' => "Owner's Capital", 'type' => 'equity'],
        ['code' => '3100', 'name' => "Owner's Drawings", 'type' => 'equity'],
        ['code' => '4000', 'name' => 'Sales Revenue', 'type' => 'income'],
        ['code' => '4100', 'name' => 'Sales Returns and Discounts', 'type' => 'contra_income'],
        ['code' => '5000', 'name' => 'Cost of Goods Sold', 'type' => 'expense'],
        ['code' => '5100', 'name' => 'Inventory Adjustments', 'type' => 'expense'],
        ['code' => '6000', 'name' => 'Transport', 'type' => 'expense'],
        ['code' => '6100', 'name' => 'Rent', 'type' => 'expense'],
        ['code' => '6200', 'name' => 'Salaries', 'type' => 'expense'],
        ['code' => '6300', 'name' => 'Power', 'type' => 'expense'],
        ['code' => '6400', 'name' => 'Airtime and Data', 'type' => 'expense'],
        ['code' => '6900', 'name' => 'Other operating expense', 'type' => 'expense'],
        ['code' => '6950', 'name' => 'Bad Debt', 'type' => 'expense'],
    ],
];
