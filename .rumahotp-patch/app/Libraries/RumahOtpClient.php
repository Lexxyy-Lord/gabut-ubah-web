<?php

namespace App\Libraries;

use RuntimeException;

class RumahOtpClient
{
    private const BASE_URL = 'https://www.rumahotp.io/api';
    private const MIN_REQUEST_INTERVAL_MICROSECONDS = 2100000;

    private $apiKey;

    public function __construct($apiKey)
    {
        $this->apiKey = trim((string) $apiKey);

        if ($this->apiKey === '') {
            throw new RuntimeException('API key RumahOTP belum diatur. Isi kolom API key provider di pengaturan admin.');
        }
    }

    public function getServices()
    {
        return $this->request('/v2/services');
    }

    public function getCountries($serviceId)
    {
        return $this->request('/v2/countries', [
            'service_id' => $serviceId,
        ]);
    }

    public function getOperators($countryName, $providerId)
    {
        return $this->request('/v2/operators', [
            'country' => $countryName,
            'provider_id' => $providerId,
        ]);
    }

    public function createOrder($numberId, $providerId, $operatorId)
    {
        return $this->request('/v2/orders', [
            'number_id' => $numberId,
            'provider_id' => $providerId,
            'operator_id' => $operatorId,
        ]);
    }

    public function getOrderStatus($orderId)
    {
        return $this->request('/v1/orders/get_status', [
            'order_id' => $orderId,
        ]);
    }

    public function setOrderStatus($orderId, $status)
    {
        $allowedStatuses = ['cancel', 'done', 'resend'];

        if (!in_array($status, $allowedStatuses, true)) {
            throw new RuntimeException('Status RumahOTP tidak valid.');
        }

        return $this->request('/v1/orders/set_status', [
            'order_id' => $orderId,
            'status' => $status,
        ]);
    }

    /**
     * Memilih nomor Indonesia, provider tersedia, dan operator "any".
     * Provider lama diprioritaskan selama masih tersedia agar harga stabil.
     */
    public function resolveIndonesiaService($serviceId, $preferredProviderId = null)
    {
        $countries = $this->getCountries($serviceId);
        $indonesia = null;

        foreach ($countries as $country) {
            $isoCode = strtolower((string) ($country['iso_code'] ?? ''));
            $name = strtolower((string) ($country['name'] ?? ''));

            if ($isoCode === 'id' || $name === 'indonesia') {
                $indonesia = $country;
                break;
            }
        }

        if (!$indonesia) {
            throw new RuntimeException('Nomor Indonesia tidak tersedia untuk layanan ini.');
        }

        $providers = array_values(array_filter($indonesia['pricelist'] ?? [], static function ($provider) {
            return !empty($provider['available'])
                && (int) ($provider['stock'] ?? 0) > 0
                && isset($provider['provider_id'], $provider['price']);
        }));

        if (empty($providers)) {
            throw new RuntimeException('Stok nomor Indonesia sedang kosong untuk layanan ini.');
        }

        usort($providers, static function ($left, $right) {
            return (float) ($left['price'] ?? 0) <=> (float) ($right['price'] ?? 0);
        });

        $selectedProvider = null;
        if ($preferredProviderId !== null && $preferredProviderId !== '') {
            foreach ($providers as $provider) {
                if ((string) $provider['provider_id'] === (string) $preferredProviderId) {
                    $selectedProvider = $provider;
                    break;
                }
            }
        }

        if (!$selectedProvider) {
            $selectedProvider = $providers[0];
        }

        $operators = $this->getOperators($indonesia['name'], $selectedProvider['provider_id']);
        $selectedOperator = null;

        foreach ($operators as $operator) {
            if (strtolower((string) ($operator['name'] ?? '')) === 'any') {
                $selectedOperator = $operator;
                break;
            }
        }

        if (!$selectedOperator && !empty($operators)) {
            $selectedOperator = $operators[0];
        }

        if (!$selectedOperator || !isset($selectedOperator['id'])) {
            throw new RuntimeException('Operator RumahOTP tidak tersedia untuk layanan ini.');
        }

        return [
            'service_id' => (string) $serviceId,
            'number_id' => (string) $indonesia['number_id'],
            'country_name' => (string) $indonesia['name'],
            'provider_id' => (string) $selectedProvider['provider_id'],
            'operator_id' => (string) $selectedOperator['id'],
            'operator_name' => (string) ($selectedOperator['name'] ?? 'any'),
            'price' => (float) $selectedProvider['price'],
            'stock' => (int) ($selectedProvider['stock'] ?? 0),
        ];
    }

    private function request($path, array $query = [])
    {
        $url = rtrim(self::BASE_URL, '/') . '/' . ltrim($path, '/');
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $lockHandle = $this->acquireRateLimitLock();

        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => [
                    'x-apikey: ' . $this->apiKey,
                    'Accept: application/json',
                    'User-Agent: WebOTP-CodeIgniter/1.0',
                ],
            ]);

            $response = curl_exec($ch);
            $curlError = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($response === false) {
                throw new RuntimeException('Gagal terhubung ke RumahOTP: ' . $curlError);
            }

            $decoded = json_decode($response, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('Respons RumahOTP tidak valid.');
            }

            if ($httpCode < 200 || $httpCode >= 300 || empty($decoded['success'])) {
                throw new RuntimeException($this->extractErrorMessage($decoded, $httpCode));
            }

            return $decoded['data'] ?? [];
        } finally {
            $this->releaseRateLimitLock($lockHandle);
        }
    }

    private function extractErrorMessage(array $response, $httpCode)
    {
        $message = $response['error']['message']
            ?? $response['data']['message']
            ?? $response['data']['messages']
            ?? $response['message']
            ?? $response['msg']
            ?? null;

        if (is_array($message)) {
            $message = implode(', ', $message);
        }

        return $message
            ? 'RumahOTP: ' . $message
            : 'RumahOTP mengembalikan HTTP ' . $httpCode . '.';
    }

    private function acquireRateLimitLock()
    {
        $directory = WRITEPATH . 'cache';
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $handle = fopen($directory . DIRECTORY_SEPARATOR . 'rumahotp-api.lock', 'c+');
        if ($handle === false) {
            throw new RuntimeException('Gagal membuat pengunci rate limit RumahOTP.');
        }

        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new RuntimeException('Gagal mengunci permintaan RumahOTP.');
        }

        rewind($handle);
        $lastRequest = (float) trim((string) stream_get_contents($handle));
        $elapsedMicroseconds = (microtime(true) - $lastRequest) * 1000000;

        if ($lastRequest > 0 && $elapsedMicroseconds < self::MIN_REQUEST_INTERVAL_MICROSECONDS) {
            usleep((int) (self::MIN_REQUEST_INTERVAL_MICROSECONDS - $elapsedMicroseconds));
        }

        return $handle;
    }

    private function releaseRateLimitLock($handle)
    {
        if (!is_resource($handle)) {
            return;
        }

        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, (string) microtime(true));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
