<?php

namespace App\Models\turbootp;

use CodeIgniter\Model;

class SistemModel extends Model
{
    protected $table = 'services_turbootp';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'service_id',
        'service_name',
        'price_provider',
        'price',
        'profit',
        'stock',
        'number_id',
        'provider_id',
        'operator_id',
        'country_name',
        'service_update',
    ];
}
