<?php

ignore_user_abort(true);
set_time_limit(60);

require __DIR__.'/vendor/autoload.php';

use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\Printer;

/* =========================
   COMMON VOID PRINT FUNCTION
========================= */
function printVoidKot($ip, $station, $order, $items, $voidReason)
{
    $port = 9100;

    try {
        $connector = new NetworkPrintConnector($ip, $port, 3);
        $printer = new Printer($connector);

        /* === HEADER (VOID) === */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 2);

        $printer->text("VOID KOT\n");
        $printer->setTextSize(1, 1);
        $printer->text(str_repeat('=', 40)."\n");

        $stationName = strtoupper($station->s_name ?? 'UNKNOWN');
        $printer->text("STATION: {$stationName}\n");
        $printer->text(str_repeat('=', 40)."\n\n");

        /* TABLE NUMBER */
        $tableNumber =
            $order->table_id
            ?? 'N/A';

        $printer->text(
            'Table   : '.$tableNumber."\n"
        );

        /* === QUEUE === */
        // $printer->setTextSize(2, 2);
        // $printer->text(" {$order->queue_number}\n");
        // $printer->setTextSize(1, 1);
        // $printer->text(str_repeat('-', 40) . "\n");

        /* === BASIC INFO === */
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        /* FLOOR NAME */
        $floorName = $order->floor_printer->name ?? 'N/A';

        $printer->text(
            'Floor   : '.$floorName."\n"
        );

        $printer->text('Queue#: '.($order->queue_number ?? '-')."\n");
        $date = new DateTime;
        $date->setTimezone(new DateTimeZone('Asia/Karachi'));

        $printer->text(
            'Date   : '.$date->format('d M Y h:i A')."\n"
        );
        $printer->text('Type   : '.strtoupper($order->dining_type)."\n");
        $printer->text(str_repeat('-', 40)."\n");

        /* === VOID NOTICE === */
        $printer->setEmphasis(true);
        $printer->text("!!! VOID ITEMS !!!\n");
        $printer->setEmphasis(false);
        $printer->text(str_repeat('-', 40)."\n");

        /* === ITEMS === */
        foreach ($items as $item) {

            $name = strtoupper($item->product_variant->product->name ?? 'N/A');
            $size = strtoupper($item->product_variant->sizes->name ?? '-');
            $qty = $item->quantity ?? 1;

            $printer->setEmphasis(true);
            $printer->text("QTY {$qty}  {$name}\n");
            $printer->setEmphasis(false);
            $printer->text("    SIZE: {$size}\n");

            foreach ($item->addon_details ?? [] as $addon) {
                $printer->text('    - '.strtoupper($addon->name)."\n");
            }

            if (! empty($voidReason)) {
                $printer->text(
                    '    Reason: '.
                    wordwrap($voidReason, 32, "\n    ")."\n"
                );
            }

            $printer->text(str_repeat('-', 40)."\n");
        }

        /* === FOOTER === */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text("!!! DO NOT PREPARE !!!\n");
        $printer->text("*** VOID KITCHEN COPY ***\n");
        $printer->setEmphasis(false);

        $printer->feed(2);
        $printer->cut();
        $printer->close();

    } catch (Throwable $e) {
        return false;
    }
    return true;
}

/* =========================
   INPUT
========================= */

$stationsJson = html_entity_decode($_POST['order'] ?? '');
if (! $stationsJson) {
    exit('❌ Missing stations data!');
}

$stationsData = json_decode($stationsJson);
if (! $stationsData) {
    exit('❌ Invalid JSON!');
}

/* =========================
   LOOP STATIONS (SAME FLOW)
========================= */
// echo "<pre>";
// print_r($stationsData);
// exit;
$lastIp = null;
foreach ($stationsData as $stationData) {

    if (empty($stationData->station) || ! is_object($stationData->station)) {
        continue;
    }

    $station = $stationData->station;
    $order = $stationData->order;
    $items = $stationData->items;
    $ip = $order->branch->ip ?? '';
    $stationIp = trim((string) ($stationData->ip ?? ($stationData->station->ip ?? '')));
    $voidReason = $stationData->void_reason ?? '';

    if ($stationIp !== '') {
        if ($lastIp !== null && $lastIp === $stationIp) {
            usleep(350000);
        }
        printVoidKot($stationIp, $station, $order, $items, $voidReason);
        $lastIp = $stationIp;
    }
}
echo '<script>window.close();</script>';
exit;
