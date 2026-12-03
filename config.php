<?php

const BLAZE_DELIVERY_TOWN = 'Nsawam';

function normalize_delivery_address(array $input): array
{
    $values = [];
    $valid_types = true;

    foreach (['community', 'street', 'house_number'] as $field) {
        $value = $input[$field] ?? '';
        if (!is_string($value)) {
            $valid_types = false;
            $value = '';
        }
        $values[$field] = trim($value);
    }

    return [
        'town' => BLAZE_DELIVERY_TOWN,
        'community' => $values['community'],
        'street' => $values['street'],
        'house_number' => $values['house_number'],
        'is_valid' => $valid_types
            && $values['community'] !== ''
            && mb_strlen($values['community']) <= 150
            && $values['street'] !== ''
            && mb_strlen($values['street']) <= 150
            && mb_strlen($values['house_number']) <= 30,
    ];
}
