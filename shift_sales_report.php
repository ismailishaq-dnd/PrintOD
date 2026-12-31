<?php

require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\Printer;

/* ==========================================================================
   HELPER FORMATTING FUNCTIONS (80mm Thermal = 48 Columns standard)
   ========================================================================== */

function printLine(Printer $printer, $char = '-', $len = 48)
{
    $printer->text(str_repeat($char, $len) . "\n");
}

function printRow(Printer $printer, $col1, $col2, $col1_width = 32, $col2_width = 16)
{
    $col1 = (string) $col1;
    $col2 = (string) $col2;
    $left = mb_strimwidth($col1, 0, $col1_width, '');
    $right = mb_strimwidth($col2, 0, $col2_width, '');
    $printer->text(sprintf("%-{$col1_width}s%{$col2_width}s\n", $left, $right));
}

function fmtVar($v)
{
    $v = round((float) $v, 2);
    if ($v == 0) {
        return '0.00';
    }
    return ($v > 0 ? '+' : '') . number_format($v, 2);
}

function wrapText($text, $width = 44)
{
    $text = trim((string) $text);
    if ($text === '') {
        return [''];
    }
    $words = preg_split('/\s+/', $text);
    $lines = [];
    $current = '';
    foreach ($words as $word) {
        $candidate = $current === '' ? $word : $current . ' ' . $word;
        if (mb_strlen($candidate) > $width && $current !== '') {
            $lines[] = $current;
            $current = $word;
        } else {
            $current = $candidate;
        }
    }
    if ($current !== '') {
        $lines[] = $current;
    }
    return $lines;
}

function printItemRow(Printer $printer, $qty, $name, $amount)
{
    // Format: 5x  Item Name                 1,250.00
    $qtyPrefix = sprintf("%3sx ", $qty);
    $leftWidth = 36;
    $rightWidth = 12;

    $itemText = $qtyPrefix . $name;
    if (mb_strlen($itemText) > $leftWidth) {
        $itemText = mb_strimwidth($itemText, 0, $leftWidth, '');
    }

    $amountFormatted = number_format((float)$amount, 2);
    $printer->text(sprintf("%-{$leftWidth}s%{$rightWidth}s\n", $itemText, $amountFormatted));
}

/* ==========================================================================
   INPUT HANDLING
   ========================================================================== */

$dataJson = html_entity_decode($_POST['report_data'] ?? '');
if (!$dataJson) {
    die("No report data received!");
}
// print($dataJson);
// exit;
$report = json_decode($dataJson);
if (!$report) {
    die("Invalid report JSON!");
}

/* ==========================================================================
   PRINTER RESOLUTION
   ========================================================================== */

$printers = $report->branch->ip ?? $report->branch->printers ?? [];
if (!is_array($printers)) {
    $printers = [[
        'ip'   => $printers,
        'port' => 9100,
    ]];
}

if (empty($printers)) {
    die("No counter printer IP configured for branch!");
}

/* ==========================================================================
   PRINTING PROCESS
   ========================================================================== */

foreach ($printers as $pInfo) {
    $ip = is_object($pInfo) ? ($pInfo->ip ?? '') : (is_array($pInfo) ? ($pInfo['ip'] ?? '') : (string)$pInfo);
    $port = is_object($pInfo) ? ($pInfo->port ?? 9100) : (is_array($pInfo) ? ($pInfo['port'] ?? 9100) : 9100);

    if (empty($ip)) continue;

    try {
        $connector = new NetworkPrintConnector($ip, $port, 3);
        $printer = new Printer($connector);

        // Header
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_EMPHASIZED);
        $printer->text(($report->branch_name ?? "OD PAKISTAN") . "\n");
        $printer->selectPrintMode();

        $printer->setEmphasis(true);
        $printer->text("SHIFT WISE SALES REPORT\n");
        $printer->setEmphasis(false);

        $printer->setJustification(Printer::JUSTIFY_LEFT);
        printLine($printer, '=');

        printRow($printer, "Branch: " . ($report->branch_name ?? 'N/A'), "");
        printRow($printer, "Cashier: " . ($report->cashier_name ?? 'N/A'), "");
        printRow($printer, "Shift: " . ($report->shift_name ?? 'Current Shift') . " (#" . ($report->shift_id ?? '1') . ")", "");
        printRow($printer, "Shift Started: " . ($report->shift_start_time ?? 'N/A'), "");
        printRow($printer, "Report Printed: " . ($report->printed_at ?? date('d-M-Y h:i A')), "");
        printLine($printer, '=');

        // 1. Category Wise Sales
        $printer->setEmphasis(true);
        $printer->text("CATEGORY-WISE ITEM SALES\n");
        $printer->setEmphasis(false);
        printLine($printer, '-');

        if (!empty($report->categories)) {
            foreach ($report->categories as $cat) {
                // Category Heading
                $printer->setEmphasis(true);
                $printer->text(strtoupper($cat->category_name) . "\n");
                $printer->setEmphasis(false);

                // Items in this Category
                if (!empty($cat->items)) {
                    foreach ($cat->items as $item) {
                        printItemRow($printer, $item->qty, $item->name, $item->total_amount);
                    }
                }
                printLine($printer, '-');
            }
        } else {
            $printer->text("  No sales recorded for this shift.\n");
            printLine($printer, '-');
        }

        // 2. Financial Summary
        $printer->setEmphasis(true);
        $printer->text("FINANCIAL SUMMARY\n");
        $printer->setEmphasis(false);
        printLine($printer, '-');

        printRow($printer, "Gross Sales:", number_format((float)($report->financials->gross_sales ?? 0), 2));
        printRow($printer, "(-) Discount (Less):", "(" . number_format((float)($report->financials->total_discount ?? 0), 2) . ")");
        $manualDisc = (float)($report->financials->manual_discount ?? 0);
        $otherDisc = (float)($report->financials->other_discount ?? max(0, (float)($report->financials->total_discount ?? 0) - $manualDisc));
        printRow($printer, "  Manual Discount:", number_format($manualDisc, 2));
        printRow($printer, "  Other Discount:", number_format($otherDisc, 2));
        printLine($printer, '.');
        $printer->setEmphasis(true);
        printRow($printer, "Net Sales:", number_format((float)($report->financials->net_sales ?? 0), 2));
        $printer->setEmphasis(false);
        printRow($printer, "(+) Sales Tax:", number_format((float)($report->financials->sales_tax ?? 0), 2));
        printRow($printer, "(+) Platform Charges:", number_format((float)($report->financials->platform_charges ?? 0), 2));
        if ((float)($report->financials->total_tips ?? 0) > 0) {
            printRow($printer, "(+) Card Tips:", number_format((float)$report->financials->total_tips, 2));
        }
        printLine($printer, '=');

        $printer->setEmphasis(true);
        printRow($printer, "TOTAL COLLECTED:", number_format((float)($report->financials->total_collected ?? 0), 2));
        $printer->setEmphasis(false);
        printLine($printer, '=');

        // 3. Payment Mode Breakdown
        $printer->setEmphasis(true);
        $printer->text("PAYMENT BREAKDOWN\n");
        $printer->setEmphasis(false);
        printLine($printer, '-');

        printRow($printer, "Cash:", number_format((float)($report->payments->cash ?? 0), 2));
        printRow($printer, "Card:", number_format((float)($report->payments->card ?? 0), 2));
        printRow($printer, "Online / Wallet:", number_format((float)($report->payments->online ?? 0), 2));
        printRow($printer, "Credit:", number_format((float)($report->payments->credit ?? 0), 2));
        printLine($printer, '-');
        $printer->setEmphasis(true);
        printRow($printer, "Total Payment:", number_format((float)($report->financials->total_collected ?? 0), 2));
        $printer->setEmphasis(false);
        printLine($printer, '=');

        // 4. Transaction Summary
        $printer->setEmphasis(true);
        $printer->text("TRANSACTION SUMMARY\n");
        $printer->setEmphasis(false);
        printLine($printer, '-');

        printRow($printer, "Cash Transactions:", (string)($report->transactions->cash_count ?? 0));
        printRow($printer, "Card Transactions:", (string)($report->transactions->card_count ?? 0));
        printRow($printer, "Online Transactions:", (string)($report->transactions->online_count ?? 0));
        printRow($printer, "Credit Transactions:", (string)($report->transactions->credit_count ?? 0));
        printLine($printer, '-');
        $printer->setEmphasis(true);
        printRow($printer, "Total Transactions:", (string)($report->transactions->total_count ?? 0));
        $printer->setEmphasis(false);
        printLine($printer, '=');

        // 4b. Payment Channel Breakdown
        if (!empty($report->payment_channels)) {
            $printer->setEmphasis(true);
            $printer->text("PAYMENT CHANNEL BREAKDOWN\n");
            $printer->setEmphasis(false);
            printLine($printer, '-');
            foreach ($report->payment_channels as $ch) {
                $chLabel = strtoupper($ch->channel ?? 'POS') . " (" . (int)($ch->orders_count ?? 0) . " Orders):";
                printRow($printer, $chLabel, number_format((float)($ch->amount ?? 0), 2));
            }
            printLine($printer, '=');
        }

        // 5. Applied Discounts Detail
        $printer->setEmphasis(true);
        $printer->text("DISCOUNTS APPLIED\n");
        $printer->setEmphasis(false);
        printLine($printer, '-');

        if (!empty($report->discounts_applied)) {
            foreach ($report->discounts_applied as $disc) {
                printRow($printer, $disc->name . " (" . $disc->count . "x):", "(" . number_format((float)$disc->amount, 2) . ")");
            }
            printLine($printer, '-');
            $printer->setEmphasis(true);
            printRow($printer, "Total Discounts:", "(" . number_format((float)($report->financials->total_discount ?? 0), 2) . ")");
            $printer->setEmphasis(false);
        } else {
            $printer->text("  No discounts applied during this shift.\n");
        }

        // 6. Cashier Audit (variance) — present on shift close/continue payloads
        if (!empty($report->audit)) {
            $audit = $report->audit;
            printLine($printer, '=');
            $printer->setEmphasis(true);
            $printer->text("CASHIER AUDIT\n");
            $printer->setEmphasis(false);
            printLine($printer, '-');

            if (!empty($audit->cashier_name)) {
                printRow($printer, "Cashier: " . $audit->cashier_name, "");
            }
            if (!empty($audit->window_start) || !empty($audit->window_end)) {
                printRow($printer, "Window: " . ($audit->window_start ?? '') . " - " . ($audit->window_end ?? ''), "");
            }
            printLine($printer, '.');

            printRow($printer, "MODE", "SYS / CNT / VAR");
            printLine($printer, '.');

            if (!empty($audit->money)) {
                foreach ($audit->money as $m) {
                    $sys = number_format((float)($m->system ?? 0), 2);
                    $ent = number_format((float)($m->entered ?? 0), 2);
                    $var = fmtVar($m->variance ?? 0);
                    $printer->setEmphasis(true);
                    $printer->text(strtoupper($m->label ?? '') . "\n");
                    $printer->setEmphasis(false);
                    $printer->text(sprintf("  Sys: %-10s Cnt: %-10s Var: %s\n", $sys, $ent, $var));
                }
            } else {
                $printer->text("  No payment data.\n");
            }
            printLine($printer, '=');

            // Display items stock audit
            $printer->setEmphasis(true);
            $printer->text("DISPLAY ITEMS STOCK AUDIT\n");
            $printer->setEmphasis(false);
            printLine($printer, '-');
            $printer->text("Exp = Recv - Sold + Ref + Void\n");
            printLine($printer, '.');

            if (!empty($audit->items)) {
                foreach ($audit->items as $item) {
                    $name = strtoupper($item->name ?? 'Item');
                    $size = strtoupper($item->size ?? '');
                    $label = $size !== '' ? $name . ' (' . $size . ')' : $name;
                    $printer->setEmphasis(true);
                    foreach (wrapText($label, 42) as $nameLine) {
                        $printer->text("  " . $nameLine . "\n");
                    }
                    $printer->setEmphasis(false);
                    $fmtQty = function ($v) {
                        return rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
                    };
                    $printer->text(sprintf(
                        "  Recv: %-4s Sold: %-4s Ref: %-4s Void: %s\n",
                        $fmtQty($item->received ?? 0),
                        $fmtQty($item->sold ?? 0),
                        $fmtQty($item->refund ?? 0),
                        $fmtQty($item->void ?? 0)
                    ));
                    $printer->text(sprintf(
                        "  Exp:  %-4s Cnt:  %-4s Var:  %s\n",
                        $fmtQty($item->expected ?? 0),
                        $fmtQty($item->counted ?? 0),
                        fmtVar($item->variance ?? 0)
                    ));
                    printLine($printer, '.');
                }
            } else {
                $printer->text("  No display items recorded.\n");
                printLine($printer, '-');
            }

            if (!empty($audit->totals)) {
                $t = $audit->totals;
                printLine($printer, '=');
                $printer->setEmphasis(true);
                $printer->text("AUDIT TOTALS\n");
                $printer->setEmphasis(false);
                printLine($printer, '-');
                $fmtQty = function ($v) {
                    return rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
                };
                printRow($printer, "Received:", $fmtQty($t->received ?? 0));
                printRow($printer, "Sold:", $fmtQty($t->sold ?? 0));
                printRow($printer, "Refund:", $fmtQty($t->refund ?? 0));
                printRow($printer, "Void:", $fmtQty($t->void ?? 0));
                printRow($printer, "Expected:", $fmtQty($t->expected ?? 0));
                printRow($printer, "Counted:", $fmtQty($t->counted ?? 0));
                $printer->setEmphasis(true);
                printRow($printer, "VARIANCE:", fmtVar($t->variance ?? 0));
                $printer->setEmphasis(false);
            }
        }

        printLine($printer, '=');
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("\n*** END OF REPORT ***\n\n");
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        // Log printer error or continue
        error_log("Shift Report Printer Error: " . $e->getMessage());
    }
}

echo json_encode(['status' => true, 'message' => 'Shift sales report sent to printer.']);

