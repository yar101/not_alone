<?php

namespace App\Enums;

enum WalletTransactionType: string
{
    case Withdrawal = 'withdrawal';
    case OrderPayout = 'order_payout';
    case OrderRefund = 'order_refund';
    case PackPurchase = 'pack_purchase';
    case PackSale = 'pack_sale';
    case PlatformFee = 'platform_fee';
    case AdminAdjustment = 'admin_adjustment';
    case OrderClawback = 'order_clawback';
    case CustomerServiceFee = 'customer_service_fee';
    case DonationSent = 'donation_sent';
    case DonationReceived = 'donation_received';
    case DonationFee = 'donation_fee';
    case FramePurchase = 'frame_purchase';
    case GatewayPayment = 'gateway_payment';

    public function label(): string
    {
        return match ($this) {
            self::Withdrawal => 'Вывод средств',
            self::OrderPayout => 'Оплата за заказ',
            self::OrderRefund => 'Возврат по заказу',
            self::PackPurchase => 'Покупка пака',
            self::PackSale => 'Продажа пака',
            self::PlatformFee => 'Комиссия',
            self::AdminAdjustment => 'Корректировка администратором',
            self::OrderClawback => 'Списание по спору',
            self::CustomerServiceFee => 'Сервисный сбор',
            self::DonationSent => 'Отправка доната',
            self::DonationReceived => 'Получение доната',
            self::DonationFee => 'Комиссия за донат',
            self::FramePurchase => 'Покупка рамки',
            self::GatewayPayment => 'Прямая оплата заказа',
        };
    }

    public function isCredit(): bool
    {
        return match ($this) {
            self::OrderPayout, self::OrderRefund, self::PackSale, self::DonationReceived => true,
            self::Withdrawal, self::PackPurchase, self::PlatformFee, self::OrderClawback, self::CustomerServiceFee, self::DonationSent, self::DonationFee, self::FramePurchase, self::GatewayPayment => false,
            self::AdminAdjustment => false,
        };
    }
}
