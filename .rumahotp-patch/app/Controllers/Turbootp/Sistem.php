<?php

namespace App\Controllers\Turbootp;

use App\Controllers\BaseController;
use App\Libraries\RumahOtpClient;
use App\Models\RiwayatSaldoModel;
use App\Models\turbootp\OrderModel;
use App\Models\turbootp\ServicesModel;
use App\Models\UserModel;
use CodeIgniter\API\ResponseTrait;
use RuntimeException;
use Throwable;

class Sistem extends BaseController
{
    use ResponseTrait;

    public function getServices()
    {
        set_time_limit(0);

        try {
            $settings = $this->getSettingsData();
            $client = $this->createRumahOtpClient($settings);
            $providerServices = $client->getServices();
            $servicesModel = new ServicesModel();
            $servicesModel->builder()->set('stock', 0)->update();
            $updated = 0;
            $skipped = [];

            foreach ($providerServices as $providerService) {
                $serviceId = (string) ($providerService['service_code'] ?? '');
                $serviceName = (string) ($providerService['service_name'] ?? '');

                if ($serviceId === '' || $serviceName === '') {
                    continue;
                }

                try {
                    $existing = $servicesModel->where('service_id', $serviceId)->first();
                    $resolved = $client->resolveIndonesiaService(
                        $serviceId,
                        $existing['provider_id'] ?? null
                    );

                    $profitMargin = (float) $resolved['price'] * ((float) ($settings['profit'] ?? 0) / 100);
                    $insertData = [
                        'service_id' => $serviceId,
                        'service_name' => $serviceName,
                        'price_provider' => $resolved['price'],
                        'price' => (float) $resolved['price'] + $profitMargin,
                        'profit' => $profitMargin,
                        'stock' => $resolved['stock'],
                        'number_id' => $resolved['number_id'],
                        'provider_id' => $resolved['provider_id'],
                        'operator_id' => $resolved['operator_id'],
                        'country_name' => $resolved['country_name'],
                        'service_update' => date('Y-m-d'),
                    ];

                    if ($existing) {
                        $servicesModel->update($existing['id'], $insertData);
                    } else {
                        $servicesModel->insert($insertData);
                    }

                    $updated++;
                } catch (Throwable $e) {
                    $skipped[] = $serviceName . ': ' . $e->getMessage();
                }
            }

            return $this->respond([
                'message' => 'Sinkronisasi RumahOTP selesai.',
                'updated' => $updated,
                'skipped' => $skipped,
                'services' => $servicesModel->findAll(),
            ], 200);
        } catch (Throwable $e) {
            return $this->failServerError($e->getMessage());
        }
    }

    public function updateWaitingOrders()
    {
        if (!session()->has('isLogin')) {
            return $this->failUnauthorized('Silakan login kembali.');
        }

        $userModel = new UserModel();
        $user = $userModel->where('username', session()->get('username'))->first();
        if (!$user) {
            return $this->failUnauthorized('Pengguna tidak ditemukan.');
        }

        try {
            $settings = $this->getSettingsData();
            $client = $this->createRumahOtpClient($settings);
            $orderModel = new OrderModel();
            $waitingOrders = $orderModel->getOrdersByStatusForUser(['1'], $user['id']);
            $responses = [];

            foreach ($waitingOrders as $order) {
                $lastCheck = strtotime((string) ($order['last_sms'] ?? ''));
                if ($lastCheck && $lastCheck > time() - 10) {
                    continue;
                }

                try {
                    $providerOrder = $client->getOrderStatus($order['order_id']);
                    $providerStatus = strtolower((string) ($providerOrder['status'] ?? 'received'));
                    $otpMessage = trim((string) ($providerOrder['otp_msg'] ?? ''));
                    $otpCode = trim((string) ($providerOrder['otp_code'] ?? ''));

                    if ($providerStatus === 'canceled') {
                        $this->refundCanceledOrder($order);
                        $responses[] = [
                            'order_id' => $order['order_id'],
                            'success' => true,
                            'message' => 'Pesanan dibatalkan provider dan saldo dikembalikan.',
                            'updated_data' => ['status' => 'refund', 'sms' => 'canceled'],
                            'reloadPage' => true,
                        ];
                        continue;
                    }

                    $dataToUpdate = [
                        'last_sms' => date('Y-m-d H:i:s'),
                    ];

                    if ($otpMessage !== '' || $otpCode !== '') {
                        $dataToUpdate['status'] = '2';
                        $dataToUpdate['sms'] = $otpCode !== '' ? $otpCode : $otpMessage;
                    } elseif ($providerStatus === 'expiring') {
                        $dataToUpdate['status'] = '5';
                    } else {
                        $dataToUpdate['status'] = '1';
                    }

                    $orderModel->update($order['id'], $dataToUpdate);

                    if (isset($dataToUpdate['sms'])) {
                        $responses[] = [
                            'order_id' => $order['order_id'],
                            'success' => true,
                            'message' => 'OTP berhasil diterima.',
                            'updated_data' => $dataToUpdate,
                            'reloadPage' => true,
                        ];
                    }
                } catch (Throwable $e) {
                    $responses[] = [
                        'order_id' => $order['order_id'],
                        'success' => false,
                        'message' => $e->getMessage(),
                    ];
                }
            }

            return $this->response->setJSON($responses);
        } catch (Throwable $e) {
            return $this->failServerError($e->getMessage());
        }
    }

    public function updateAllOrders()
    {
        try {
            $settings = $this->getSettingsData();
            $client = $this->createRumahOtpClient($settings);
            $orderModel = new OrderModel();
            $activeOrders = $orderModel->getOrdersByStatus(['1', '2', '3', '4', '5']);
            $responses = [];

            foreach ($activeOrders as $order) {
                if (strtotime($order['created_at']) >= strtotime('-20 minutes')) {
                    continue;
                }

                try {
                    $client->setOrderStatus($order['order_id'], 'done');
                    $orderModel->update($order['id'], ['status' => 'done']);
                    $responses[] = [
                        'order_id' => $order['order_id'],
                        'success' => true,
                        'message' => 'Pesanan diselesaikan.',
                    ];
                } catch (Throwable $e) {
                    $responses[] = [
                        'order_id' => $order['order_id'],
                        'success' => false,
                        'message' => $e->getMessage(),
                    ];
                }
            }

            return $this->response->setJSON($responses);
        } catch (Throwable $e) {
            return $this->failServerError($e->getMessage());
        }
    }

    private function refundCanceledOrder(array $order)
    {
        $orderModel = new OrderModel();
        $freshOrder = $orderModel->where('order_id', $order['order_id'])->first();

        if (!$freshOrder || in_array(strtolower((string) $freshOrder['status']), ['refund', 'cancel', 'canceled'], true)) {
            return;
        }

        $userModel = new UserModel();
        $user = $userModel->find($freshOrder['user_id']);
        if (!$user) {
            throw new RuntimeException('Pengguna order tidak ditemukan.');
        }

        $db = \Config\Database::connect();
        $db->transBegin();

        $newBalance = (float) $user['balance'] + (float) $freshOrder['price'];
        $userModel->update($user['id'], ['balance' => $newBalance]);

        $riwayatSaldoModel = new RiwayatSaldoModel();
        $riwayatSaldoModel->insertRiwayatSaldo([
            'user_id' => $user['id'],
            'tanggal' => date('Y-m-d H:i:s'),
            'catatan' => 'Pengembalian saldo orderID ' . $freshOrder['order_id'],
            'jumlah' => $freshOrder['price'],
            'saldo_awal' => $user['balance'],
            'saldo_akhir' => $newBalance,
            'tipe' => 'Penambahan',
        ]);

        $orderModel->updateStatusRefund($freshOrder['order_id'], 'refund');

        if ($db->transStatus() === false) {
            $db->transRollback();
            throw new RuntimeException('Gagal mengembalikan saldo pesanan.');
        }

        $db->transCommit();
    }

    private function createRumahOtpClient(array $settings)
    {
        // Kolom lama tetap digunakan supaya form admin dan database lama tidak perlu dirombak.
        return new RumahOtpClient($settings['turbootp_apikey'] ?? '');
    }
}
