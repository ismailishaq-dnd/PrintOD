<?php
ignore_user_abort(true);
set_time_limit(60);
require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;

/* =========================
   HELPER FUNCTIONS
======================== */

function initPrinter($ip, $port = 9100, $maxRetries = 5)
{
    $lastException = null;
    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
        try {
            $connector = new NetworkPrintConnector($ip, $port, 3);
            return new Printer($connector);
        } catch (Throwable $e) {
            $lastException = $e;
            if ($attempt < $maxRetries) {
                usleep(500000);
            }
        }
    }
    throw $lastException;
}

function line(Printer $printer, $char = '-', $len = 40)
{
    $printer->text(str_repeat($char, $len) . "\n");
}

/* =========================
   INPUT DATA
======================== */

$stationsJson = html_entity_decode($_POST['order'] ?? '');
if (!$stationsJson) die("❌ Missing stations data!");

$stationsData = json_decode($stationsJson);
if (!$stationsData) die("❌ Invalid JSON!");

$redirectUrl = "";

/* =========================
   LOOP STATIONS
======================== */

$lastIp = null;
foreach ($stationsData as $stationData) {

    if (empty($stationData->station) || !is_object($stationData->station)) {
        continue;
    }

    $station = $stationData->station;
    $order   = $stationData->order;
    $items   = $stationData->items;
    $ip      = trim((string) ($stationData->ip ?? ($station->ip ?? '')));

    if ($ip === '') {
        continue;
    }

    if ($lastIp !== null && $lastIp === $ip) {
        usleep(350000);
    }

    $lockFile = sys_get_temp_dir() . '/printod_lock_' . preg_replace('/[^0-9a-zA-Z_]/', '_', $ip) . '.lock';
    $lockFp = @fopen($lockFile, 'c+');
    if ($lockFp) {
        flock($lockFp, LOCK_EX);
    }

    try {

        $printer = initPrinter($ip);

        /* HEADER - COMPACT */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 2);

        $stationName = strtoupper($station->s_name ?? 'UNKNOWN STATION');
        $printer->text("STATION: {$stationName}\n");

        $queue = $order->queue_number ?? '';
        $tableNo = trim((string) ($order->table_number ?? $order->floor_table->table_number ?? $order->floorTable->table_number ?? ''));
        if (!empty($queue) || $tableNo !== '') {
            $headerLine = trim(($queue !== '' ? $queue : '') . ($tableNo !== '' ? ($queue !== '' ? ' | ' : '') . 'Table: ' . $tableNo : ''));
            $printer->text("{$headerLine}\n");
        }

        $printer->setTextSize(1, 1);
        $printer->text("KITCHEN ORDER\n");
        $printer->setEmphasis(false);
        line($printer, '=');

        /* BASIC INFO */
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text('Order#: ' . ($order->order_uid ?? '-') . "\n");
        $printer->text('Date  : ' . date('d M Y  h:i A', strtotime($order->created_at)) . "\n");

        $cashier = trim(($order->staff->first_name ?? '') . ' ' . ($order->staff->last_name ?? ''));
        $printer->text('Cashier: ' . ($cashier ?: 'N/A') . "\n");
        $printer->text('Type   : ' . strtoupper($order->order_type_label ?? 'TAKE AWAY') . "\n");
        $tableNo = trim((string) ($order->table_number ?? $order->floor_table->table_number ?? $order->floorTable->table_number ?? ''));
        if ($tableNo !== '') {
            $printer->text('Table  : ' . $tableNo . "\n");
        }

        /* ORDER NOTE */
        $orderNote = trim((string) ($order->note ?? $order->order_note ?? ''));
        if ($orderNote !== '') {
            $printer->setEmphasis(true);
            $printer->text("Order Note:\n");
            $printer->setEmphasis(false);
            $printer->text(wordwrap($orderNote, 38, "\n") . "\n");
        }

        line($printer);

        /* ITEMS HEADER */
        $printer->setEmphasis(true);
        $printer->text(sprintf("%-4s %-24s %-8s\n", 'Qty', 'Item', 'Size'));
        $printer->setEmphasis(false);
        line($printer);

        /* ITEMS LIST */
        foreach ($items as $item) {

            $name = strtoupper(
                ($item->product_variant->product->name ?? 'N/A') .
                ' (' . ($item->cat_name ?? '-') . ')'
            );

            $qty  = $item->quantity ?? 1;
            $size = strtoupper($item->product_variant->sizes->name ?? '-');

            $kotLines = explode("\n", wordwrap($name, 22, "\n", true));
            $printer->text(
                sprintf("%-3s %-22s %-8s\n", $qty, $kotLines[0], $size)
            );
            for ($kIdx = 1; $kIdx < count($kotLines); $kIdx++) {
                $printer->text(
                    sprintf("%-3s %-22s\n", '', $kotLines[$kIdx])
                );
            }

            /* BOX SELECTIONS */
            if (!empty($item->box_selections)) {
                $boxItemsList = is_string($item->box_selections)
                    ? json_decode($item->box_selections, true)
                    : (array) $item->box_selections;

                if (!empty($boxItemsList)) {
                    foreach ($boxItemsList as $bItem) {
                        $bItem = (array) $bItem;
                        $bName = strtoupper($bItem['name'] ?? 'ITEM');
                        $bQty  = (int) ($bItem['quantity'] ?? 1);
                        $bVariant = !empty($bItem['variant']) ? ' (' . strtoupper($bItem['variant']) . ')' : '';
                        $printer->text("     > {$bQty}X " . wordwrap($bName . $bVariant, 30, "\n       ") . "\n");
                    }
                }
            }

            /* ADDONS */
            foreach (($item->addon_details ?? []) as $addon) {
                $printer->text('     + ' . strtoupper($addon->name) . "\n");
            }

            /* ITEM NOTES */
            if (!empty($item->notes)) {
                $printer->text(
                    '  * ' . wordwrap($item->notes, 38, "\n  ") . "\n"
                );
            }
        }

        line($printer);

        /* FOOTER */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text("*** KITCHEN COPY ***\n");
        $printer->setEmphasis(false);

        $printer->feed(1);
        $printer->cut();
        $printer->close();
        $lastIp = $ip;

    } catch (Throwable $e) {
        error_log("KotBill print error ({$ip}): " . $e->getMessage());
        continue;
    } finally {
        usleep(250000);
        if (!empty($lockFp)) {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }
}

/* =========================
   REDIRECT
======================== */
if ($redirectUrl === null || $redirectUrl === "") {
    echo "<script>window.close();</script>";
    exit;
}
