<?php

namespace App\Services;

use Openpay\Data\Openpay;
use Exception;
use Illuminate\Support\Facades\Log;

class OpenpayService
{
    protected $openpay;

    public function __construct()
    {
        $merchantId = env('OPENPAY_MERCHANT_ID');
        $apiKey = env('OPENPAY_API_KEY');
        $country = env('OPENPAY_COUNTRY');
        $publicIp = env('OPENPAY_PUBLIC_IP');


        $this->openpay = Openpay::getInstance(
            $merchantId,
            $apiKey,
            $country,
            $publicIp
        );
    }

    public function createCharge($data, $client_ip)
    {
        try {
            $chargeRequest = [
                'method' => 'card',
                'amount' => $data['amount'],
                'currency' => 'MXN',
                'description' => $data['description'],
                'order_id' => $data['order_id'] ?? uniqid('order_', true),
                'customer' => [
                    'name' => $data['name'],
                    'email' => $data['email'],
                ],
                'device_session_id' => $data['device_session_id'],
                'confirm' => false,
                'redirect_url' => $data['redirect_url'], // Asegúrate de que esta URL es válida
                'use_3d_secure' => true,
                'metadata' => [
                    'client_ip' => $client_ip
                ]
            ];

            return $this->openpay->charges->create($chargeRequest);
        } catch (Exception $e) {
            throw new Exception("Error creating charge: " . $e->getMessage());
        }
    }
}
