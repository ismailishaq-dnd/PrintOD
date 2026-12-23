<?php

require __DIR__.'/vendor/autoload.php';

use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\Printer;

/* =====================
   HELPER FUNCTIONS
===================== */

function printLine(Printer $printer, $char = '-', $len = 40)
{
    $printer->text(str_repeat($char, $len)."\n");
}



/* =====================
   INPUT
===================== */
// print_r($_POST);
// exit;
$orderJson = html_entity_decode($_POST['report_data'] ?? '');
if (! $orderJson) {
    exit('No order data received!');
}

$order = json_decode($orderJson);

if (! $order) {
    exit('Invalid order data!');
}

$redirectUrl = '';
$port = 9100;
// print_r($order->categories );
// exit;
/* =====================
   PRINT
===================== */

$printers = $order->branch->ip;

if (! is_array($printers)) {
    $printers = [[
        'ip' => $printers,
        'port' => $port ?? 9100,
    ]];
}

//  print_r($order);
//  exit;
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
        $printer->setTextSize(2, 2);
        $printer->text("DAY END REPORT\n");
        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);

        printLine($printer, '=');

        /* BRANCH INFO */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 1);
        $printer->text(strtoupper($order->branch->name ?? 'N/A')."\n");
        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);
        $printer->feed(1);

        $printer->text(($order->branch->address ?? '')."\n");
        $printer->text('Ph: '.($order->branch->phone ?? '')."\n");

        printLine($printer);

        /* DATE */
        $printer->setJustification(Printer::JUSTIFY_LEFT);
         date_default_timezone_set('Asia/Karachi');

        $printer->text('Date: '.date('d M Y h:i A')."\n");

        printLine($printer);

        /* SUMMARY */
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->setEmphasis(true);
        $printer->setUnderline(1);
        $printer->text("SUMMARY\n");
        $printer->setUnderline(false);
        $printer->setEmphasis(false);

        // Extracting the order summary details from the stdClass object
        // Extracting and printing the order summary details

        $printer->text(sprintf("%-25s %13s\n", 'Total Orders:', $order->orders->total_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'Discounted Orders:', $order->orders->discounted_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'Returned Orders:', $order->orders->returned_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'FOC Orders:', $order->orders->foc_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'Cash Orders:', $order->orders->cash_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'Card Orders:', $order->orders->card_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'Credit Orders:', $order->orders->credit ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'Dine In Orders:', $order->orders->dinein_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'Take Away Orders:', $order->orders->takeaway_orders ?? 0));
	

        printLine($printer);

        // Printing completed, pending, and refunded orders
        // $printer->text(sprintf("%-25s %13s\n", 'Completed Orders:', $order->orders->completed_orders ?? 0));
        // $printer->text(sprintf("%-25s %13s\n", 'Pending Orders:', $order->orders->pending_orders ?? 0));
        // $printer->text(sprintf("%-25s %13s\n", 'Refunded Orders:', $order->orders->refunded_orders ?? 0));

        printLine($printer);

        // Printing POS, Web, and App Orders
        $printer->text(sprintf("%-25s %13s\n", 'POS Orders:', $order->orders->pos_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'Web Orders:', $order->orders->web_orders ?? 0));
        $printer->text(sprintf("%-25s %13s\n", 'App Orders:', $order->orders->mobile_orders ?? 0));

        printLine($printer);

        // Add the categories section at the end (fetching all categories)
        foreach ($order->categories as $category) {
            $printer->text(sprintf("%-25s %13s\n", $category->cat_name.':', $category->total_items ?? 'N/A'));
        }

        /*
        |--------------------------------------------------------------------------
        | 🚫 VOID ITEMS REPORT
        |--------------------------------------------------------------------------
        */
        $voidItems = $order->reports->void_items ?? [];
        $refundOrders = $order->reports->refund_orders ?? [];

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

        /* FOOTER */
        printLine($printer, '=');
        $printer->setJustification(Printer::JUSTIFY_CENTER);

        $printer->text("End of Day Report\n");
        $printer->text("Powered by DoodlenDash\n");
        $printer->text("https://doodlendash.com\n");

        $printer->feed(2);
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        echo json_encode([
            'status' => false,
            'message' => $e->getMessage(),
        ]);
        exit;
    }
}

echo '<script>window.close();</script>';
exit;
