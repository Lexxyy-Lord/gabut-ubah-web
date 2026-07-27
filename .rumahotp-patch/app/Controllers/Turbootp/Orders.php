<?php

namespace App\Controllers\Turbootp;

use App\Controllers\BaseController;
use App\Libraries\RumahOtpClient;
use App\Models\RiwayatSaldoModel;
use App\Models\turbootp\OrderModel;
use App\Models\turbootp\ServicesModel;
use App\Models\turbootp\SistemModel;
use App\Models\UserModel;
use RuntimeException;
use Throwable;

class Orders extends BaseController
{
    protected $session;
    protected $userModel;

    public function __construct()
    {
        $this->session = \Config\Services::session();
        $this->userModel = new UserModel();
    }

    public function index()
    {
        if (!$this->session->has('isLogin')) {
            return redirect()->to('/auth/login');
        }

        $sistemModel = new SistemModel();
        $data['services'] = $sistemModel
            ->where('stock >', 0)
            ->orderBy('service_name', 'ASC')
            ->findAll();

        $orderModel = new OrderModel();
        $username = $this->session->get('username');
        $user = $this->userModel->where('username', $username)->first();

        if (!empty($user) && isset($user['id'])) {
            $data['orders'] = $orderModel->getNewOrdersByUserId($user['id']);

            foreach ($data['orders'] as &$order) {
                $order['countdown'] = $this->calculateCountdown($order['created_at']);
            }
            unset($order);
        } else {
            $data['orders'] = [];
        }

        $settings = $this->getSettingsData();
        $currentSegment = $this->request->uri->getSegment(1);

        $data += [
            'username' => $user['username'],
            'balance' => $user['balance'],
            'web_logo' => $settings['web_logo'],
            'web_icon' => $settings['web_icon'],
            'web_title' => $settings['web_title'],
            'web_author' => $settings['web_author'],
            'web_description' => $settings['web_description'],
            'web_keywords' => $settings['web_keywords'],
            'currentSegment' => $currentSegment,
        ];

        return view('user/turbootp/orders', $data);
    }

    private function calculateCountdown($createdAt)
    {
        $difference = time() - strtotime($createdAt);
        $countdown = 20 * 60 - $difference;

        return max($countdown, 0);
    }

    public function placeOrder()
    {
        if (!$this->session->has('isLogin')) {
            return redirect()->to('/auth/login');
        }

        $serviceId = trim((string) $this->request->getPost('service'));
        if ($serviceId === '') {
            $this->session->setFlashdata('message', 'ID layanan tidak valid.');
            return redirect()->to('orders');
        }

        $servicesModel = new ServicesModel();
        $service = $servicesModel->getByServiceId($serviceId);
        if (!$service) {
            $this->session->setFlashdata('message', 'Layanan tidak ditemukan. Silakan sinkronkan layanan RumahOTP.');
            return redirect()->to('orders');
        }

        $username = $this->session->get('username');
        $user = $this->userModel->where('username', $username)->first();
        if (!$user || empty($user['id'])) {
            return redirect()->to('/auth/login');
        }

        $providerOrderId = null;

        try {
            $settings = $this->getSettingsData();
            $client = $this->createRumahOtpClient($settings);
            $resolved = $client->resolveIndonesiaService($serviceId, $service['provider_id'] ?? null);

            $profit = max(0, (float) ($service['profit'] ?? 0));
            if ($profit <= 0) {
                $profit = (float) $resolved['price'] * ((float) ($settings['profit'] ?? 0) / 100);
            }

            $quotedPrice = (float) $resolved['price'] + $profit;
            if ((float) $user['balance'] < $quotedPrice) {
                throw new RuntimeException('Saldo tidak mencukupi.');
            }

            $servicesModel->update($service['id'], [
                'price_provider' => $resolved['price'],
                'price' => $quotedPrice,
                'profit' => $profit,
                'stock' => $resolved['stock'],
                'number_id' => $resolved['number_id'],
                'provider_id' => $resolved['provider_id'],
                'operator_id' => $resolved['operator_id'],
                'country_name' => $resolved['country_name'],
                'service_update' => date('Y-m-d'),
            ]);

            $providerOrder = $client->createOrder(
                $resolved['number_id'],
                $resolved['provider_id'],
                $resolved['operator_id']
            );

            if (empty($providerOrder['order_id']) || empty($providerOrder['phone_number'])) {
                throw new RuntimeException('RumahOTP tidak mengembalikan data order yang lengkap.');
            }

            $providerOrderId = (string) $providerOrder['order_id'];
            $providerPrice = (float) ($providerOrder['price'] ?? $resolved['price']);
            $sellingPrice = $providerPrice + $profit;

            $freshUser = $this->userModel->find($user['id']);
            if (!$freshUser || (float) $freshUser['balance'] < $sellingPrice) {
                $client->setOrderStatus($providerOrderId, 'cancel');
                throw new RuntimeException('Saldo tidak mencukupi setelah harga provider diperbarui. Pesanan dibatalkan.');
            }

            $db = \Config\Database::connect();
            $db->transBegin();

            $saldoAwal = (float) $freshUser['balance'];
            $saldoAkhir = $saldoAwal - $sellingPrice;

            if (!$this->userModel->update($freshUser['id'], ['balance' => $saldoAkhir])) {
                throw new RuntimeException('Gagal memotong saldo pengguna.');
            }

            $riwayatSaldoModel = new RiwayatSaldoModel();
            if (!$riwayatSaldoModel->insert([
                'user_id' => $freshUser['id'],
                'tanggal' => date('Y-m-d H:i:s'),
                'catatan' => 'Pembelian OrderID: ' . $providerOrderId,
                'jumlah' => $sellingPrice,
                'saldo_awal' => $saldoAwal,
                'saldo_akhir' => $saldoAkhir,
                'tipe' => 'Pengurangan',
            ])) {
                throw new RuntimeException('Gagal menyimpan riwayat saldo.');
            }

            $orderModel = new OrderModel();
            if (!$orderModel->insert([
                'user_id' => $freshUser['id'],
                'order_id' => $providerOrderId,
                'service_name' => (string) ($providerOrder['service'] ?? $service['service_name']),
                'operator_name' => (string) ($providerOrder['operator'] ?? $resolved['operator_name']),
                'country' => (string) ($providerOrder['country'] ?? $resolved['country_name']),
                'number' => (string) $providerOrder['phone_number'],
                'price' => $sellingPrice,
                'profit' => $sellingPrice - $providerPrice,
                'status' => '1',
                'sms' => 'waiting',
                'status_sms' => 0,
                'last_sms' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s'),
            ])) {
                throw new RuntimeException('Gagal menyimpan pesanan.');
            }

            if ($db->transStatus() === false) {
                throw new RuntimeException('Transaksi database gagal.');
            }

            $db->transCommit();
            $this->session->setFlashdata('success', 'Order berhasil dilakukan.');
        } catch (Throwable $e) {
            if (isset($db)) {
                $db->transRollback();
            }

            if ($providerOrderId !== null && isset($client)) {
                try {
                    $client->setOrderStatus($providerOrderId, 'cancel');
                } catch (Throwable $ignored) {
                    // Hindari menutupi pesan error utama.
                }
            }

            $this->session->setFlashdata('message', $e->getMessage());
        }

        return redirect()->to('orders');
    }

    public function changeStatusCancel($orderId)
    {
        try {
            $order = $this->getOwnedOrder($orderId);
            if (in_array(strtolower((string) $order['status']), ['refund', 'cancel', 'canceled'], true)) {
                throw new RuntimeException('Pesanan ini sudah dibatalkan.');
            }

            $settings = $this->getSettingsData();
            $client = $this->createRumahOtpClient($settings);
            $client->setOrderStatus($orderId, 'cancel');

            $user = $this->userModel->find($order['user_id']);
            if (!$user) {
                throw new RuntimeException('Pengguna tidak ditemukan.');
            }

            $db = \Config\Database::connect();
            $db->transBegin();

            $newBalance = (float) $user['balance'] + (float) $order['price'];
            if (!$this->userModel->update($user['id'], ['balance' => $newBalance])) {
                throw new RuntimeException('Gagal memperbarui saldo pengguna.');
            }

            $riwayatSaldoModel = new RiwayatSaldoModel();
            if (!$riwayatSaldoModel->insertRiwayatSaldo([
                'user_id' => $user['id'],
                'tanggal' => date('Y-m-d H:i:s'),
                'catatan' => 'Pengembalian saldo orderID ' . $orderId,
                'jumlah' => $order['price'],
                'saldo_awal' => $user['balance'],
                'saldo_akhir' => $newBalance,
                'tipe' => 'Penambahan',
            ])) {
                throw new RuntimeException('Gagal menyimpan riwayat refund.');
            }

            $orderModel = new OrderModel();
            $orderModel->updateStatusRefund($orderId, 'refund');

            if ($db->transStatus() === false) {
                throw new RuntimeException('Transaksi refund gagal.');
            }

            $db->transCommit();
            session()->setFlashdata('success', 'Pesanan berhasil dibatalkan.');
        } catch (Throwable $e) {
            if (isset($db)) {
                $db->transRollback();
            }
            session()->setFlashdata('error', $e->getMessage());
        }

        return redirect()->back();
    }

    public function retryOrder($orderId)
    {
        try {
            $this->getOwnedOrder($orderId);
            $settings = $this->getSettingsData();
            $client = $this->createRumahOtpClient($settings);
            $client->setOrderStatus($orderId, 'resend');

            $orderModel = new OrderModel();
            $orderModel->where('order_id', $orderId)->set([
                'sms' => 'resending',
                'status' => '1',
                'last_sms' => date('Y-m-d H:i:s'),
            ])->update();

            session()->setFlashdata('success', 'OTP berhasil diminta ulang.');
        } catch (Throwable $e) {
            session()->setFlashdata('error', $e->getMessage());
        }

        return redirect()->back();
    }

    public function doneOrder($orderId)
    {
        try {
            $this->getOwnedOrder($orderId);
            $settings = $this->getSettingsData();
            $client = $this->createRumahOtpClient($settings);
            $client->setOrderStatus($orderId, 'done');

            $orderModel = new OrderModel();
            $orderModel->updateStatusDone($orderId, 'done');
            session()->setFlashdata('success', 'Pesanan berhasil diselesaikan.');
        } catch (Throwable $e) {
            session()->setFlashdata('error', $e->getMessage());
        }

        return redirect()->back();
    }

    private function createRumahOtpClient(array $settings)
    {
        // Nama kolom lama dipertahankan agar form dan database lama tidak berubah.
        return new RumahOtpClient($settings['turbootp_apikey'] ?? '');
    }

    private function getOwnedOrder($orderId)
    {
        if (!$this->session->has('isLogin')) {
            throw new RuntimeException('Silakan login kembali.');
        }

        $user = $this->userModel
            ->where('username', $this->session->get('username'))
            ->first();

        if (!$user) {
            throw new RuntimeException('Pengguna tidak ditemukan.');
        }

        $orderModel = new OrderModel();
        $order = $orderModel
            ->where('order_id', (string) $orderId)
            ->where('user_id', $user['id'])
            ->first();

        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        return $order;
    }
}
