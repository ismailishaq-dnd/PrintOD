<?php
require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\EscposImage;

/* =====================
   HELPER FUNCTIONS
===================== */

function printLine(Printer $printer, $char = '-', $len = 40)
{
    $printer->text(str_repeat($char, $len) . "\n");
}



/* =====================
   INPUT
===================== */
// print_r($_POST);
// exit;
$orderJson = html_entity_decode($_POST['print_data'] ?? '');
if (!$orderJson) die("No order data received!");

$order = json_decode($orderJson);

if (!$order) die("Invalid order data!");

$redirectUrl = "";
$port = 9100;

/* =====================
   PRINT
===================== */


// print_r($orderJson);
$printers = $order->branch->ip;

if (!is_array($printers)) {
    $printers = [[
        'ip'   => $printers,
        'port' => $port ?? 9100
    ]];
}

//  print_r($order);
//  exit;
/*
|--------------------------------------------------------------------------
| 🔥 EXTRACT DATA
|--------------------------------------------------------------------------
*/

// CASH
$cleanCash = [];
foreach ($order as $key => $value) {
    if (preg_match('/cash_notes\[(\d+)\]/', $key, $match)) {
        $cleanCash[$match[1]] = (int)$value;
    }
}

// INGREDIENTS
$ingredients = $order->ingredients ?? [];

// USER
$user = $order->userinfo 
     ?? ($order->extra->userinfo ?? 'N/A');

// BRANCH
$branch = $order->branch 
       ?? ($order->extra->branch ?? null);
// print_r($order);
// exit;

/*
|--------------------------------------------------------------------------
| 🖨️ PRINT START
|--------------------------------------------------------------------------
*/

foreach ($printers as $printerConfig) {

    try {

        $printer = new Printer(
            new NetworkPrintConnector(
                $printerConfig['ip'],
                $printerConfig['port'] ?? 9100
            )
        );

        /* LOGO */
           $logoPath = __DIR__ . '/images/logo_loop.png';

            if (file_exists($logoPath)) {
                $logo = EscposImage::load($logoPath, false);
                $printer->feed(1);
                $printer->setJustification(Printer::JUSTIFY_CENTER);
                $printer->bitImage($logo);
            }

        /* HEADER */
        $printer->feed();
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2,2);
        $actionLabel = strtoupper($order->action ?? '');
        if ($actionLabel === 'OPENING') {
            $actionLabel = 'SHIFT START';
        } elseif ($actionLabel === 'CLOSING') {
            $actionLabel = 'SHIFT CLOSE';
        }
        $printer->text("SHIFT REPORT\n" . $actionLabel . "\n");
        $printer->setTextSize(1,1);
        $printer->setEmphasis(false);

        printLine($printer, '=');

        /* BRANCH */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 1);
        $printer->text(strtoupper($branch->name ?? 'N/A') . "\n");
        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);
        $printer->feed(1);

        $printer->text(($branch->address ?? '') . "\n");
        $printer->text("Ph: " . ($branch->phone ?? '') . "\n");

        printLine($printer);

        /* USER & DATE */
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text("User: " . $user . "\n");
        date_default_timezone_set('Asia/Karachi');

        $printer->text("Date: " . date('d M Y h:i A') . "\n");

        printLine($printer);

        /*
        |--------------------------------------------------------------------------
        | 💰 CASH SECTION
        |--------------------------------------------------------------------------
        */
        $printer->setEmphasis(true);
        $printer->text("CASH DETAILS\n");
        $printer->setEmphasis(false);

        printLine($printer);

        $totalCash = 0;

        foreach ($cleanCash as $note => $qty) {

            if ($qty <= 0) continue;

            $amount = $note * $qty;
            $totalCash += $amount;

            $printer->text(sprintf(
                "%-10s x %-5s = %8s\n",
                $note,
                $qty,
                number_format($amount, 0)
            ));
        }

        printLine($printer);

        $printer->setEmphasis(true);
        $printer->text(sprintf(
            "%-20s %10s\n",
            'Total Cash:',
            number_format($totalCash, 0)
        ));
        $printer->setEmphasis(false);

        /*
        |--------------------------------------------------------------------------
        | 🥛 INGREDIENT SECTION
        |--------------------------------------------------------------------------
        */
        $printer->feed();
        $printer->setEmphasis(true);
        $printer->text("INGREDIENTS\n");
        $printer->setEmphasis(false);

        printLine($printer);

        foreach ($ingredients as $ing) {

            if ($ing->qty <= 0) continue;

            $name = strtoupper($ing->name);
            $qty  = $ing->qty;

            $printer->text(sprintf(
                "%-25s %10s\n",
                substr($name, 0, 25),
                $qty
            ));
        }

        /*
        |--------------------------------------------------------------------------
        | 🚫 VOID ITEMS REPORT (closing / continue only)
        |--------------------------------------------------------------------------
        */
        $actionRaw = strtolower($order->action ?? '');
        $voidItems = $order->void_items ?? [];
        $refundOrders = $order->refund_orders ?? [];

        if (in_array($actionRaw, ['closing', 'continue'], true)) {

            $printer->feed();
            $printer->setEmphasis(true);
            $printer->text("VOID ITEMS\n");
            $printer->setEmphasis(false);

            printLine($printer);

            if (!empty($voidItems)) {
                foreach ($voidItems as $v) {
                    $vName = strtoupper(trim(($v->name ?? 'ITEM') . (!empty($v->size) ? ' - ' . $v->size : '')));
                    $printer->text(sprintf(
                        "%-22s %5s\n",
                        substr($vName, 0, 22),
                        'x' . ($v->qty ?? 0)
                    ));
                    if (!empty($v->order)) {
                        $printer->text(sprintf("    Order: %s\n", $v->order));
                    }
                }
                $printer->text(sprintf(
                    "%-20s %10s\n",
                    'Total Voided:',
                    array_sum(array_map(fn($v) => (int)($v->qty ?? 0), $voidItems))
                ));
            } else {
                $printer->text("None\n");
            }

            /*
            |--------------------------------------------------------------------------
            | 💸 REFUND ORDERS REPORT
            |--------------------------------------------------------------------------
            */
            $printer->feed();
            $printer->setEmphasis(true);
            $printer->text("REFUND ORDERS\n");
            $printer->setEmphasis(false);

            printLine($printer);

            if (!empty($refundOrders)) {
                foreach ($refundOrders as $r) {
                    $printer->text(sprintf(
                        "%-14s %10s %12s\n",
                        substr($r->order ?? 'N/A', 0, 14),
                        number_format((float)($r->amount ?? 0), 0),
                        $r->at ?? ''
                    ));
                }
                $printer->text(sprintf(
                    "%-20s %10s\n",
                    'Total Refund:',
                    number_format(array_sum(array_map(fn($r) => (float)($r->amount ?? 0), $refundOrders)), 0)
                ));
            } else {
                $printer->text("None\n");
            }

            printLine($printer);
        }

        /*
        |--------------------------------------------------------------------------
        | FOOTER
        |--------------------------------------------------------------------------
        */
        printLine($printer, '=');

        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("Shift Inventory Report\n");
        $printer->text("Generated Automatically\n");
        $printer->text("Powered by DoodlenDash\n");

        /* SIGNATURE */
        $printer->feed();
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text("\nCashier Signature: __________\n");
        $printer->text("Manager Signature: __________\n");

        $printer->feed(2);
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        echo json_encode([
            'status' => false,
            'message' => $e->getMessage()
        ]);
        exit;
    }
}

 
        echo "<script>window.close();</script>";
        exit;
    




