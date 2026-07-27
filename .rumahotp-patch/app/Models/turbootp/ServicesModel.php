<?php

namespace App\Models\turbootp;

use CodeIgniter\Model;

class ServicesModel extends Model
{
    protected $table = 'services_turbootp';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'service_id',
        'service_name',
        'country_id',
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

    public function getProfitByServiceId($serviceId)
    {
        $service = $this->where('service_id', $serviceId)->first();

        return $service ? $service['profit'] : 0;
    }

    public function getByServiceId($serviceId)
    {
        return $this->where('service_id', $serviceId)->first();
    }

    public function updateService($id, $data)
    {
        return $this->update($id, $data);
    }

    public function deleteService($id)
    {
        return $this->delete($id);
    }
}
