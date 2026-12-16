<?php

use App\Services\OrderExpirationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('orders:expire-overdue', function () {
    $count = OrderExpirationService::expireOverdueOrders(true);
    $this->info("Đã tự động hủy và hoàn tồn kho cho {$count} đơn hàng quá hạn thanh toán 15 phút.");
})->purpose('Hủy các đơn hàng thanh toán trực tuyến quá hạn 15 phút và hoàn lại tồn kho');

Schedule::command('orders:expire-overdue')->everyMinute();
