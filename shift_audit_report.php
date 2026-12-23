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

/* ==========================================================================
   INPUT HANDLING
   ========================================================================== */

$dataJson = html_entity_decode($_POST['report_data'] ?? '');
if (!$dataJson) {
    die("No report data received!");
}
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
        $printer->text(($report->title ?? "SHIFT AUDIT REPORT") . "\n");
        $printer->setEmphasis(false);

        $printer->setJustification(Printer::JUSTIFY_LEFT);
        printLine($printer, '=');

        printRow($printer, "Branch: " . ($report->branch_name ?? 'N/A'), "");
        printRow($printer, "Cashier: " . ($report->cashier_name ?? 'N/A'), "");
        printRow($printer, "Shift From: " . ($report->window_start ?? 'N/A'), "");
        printRow($printer, "Shift To: " . ($report->window_end ?? 'N/A'), "");
        printRow($printer, "Printed: " . ($report->printed_at ?? date('d-M-Y h:i A')), "");
        printLine($printer, '=');

        // 1. Cash / Card / Credit audit
        $printer->setEmphasis(true);
        $printer->text("CASH COLLECTION AUDIT\n");
        $printer->setEmphasis(false);
        printLine($printer, '-');

        printRow($printer, "MODE", "SYSTEM / COUNTED / VAR");
        printLine($printer, '.');

        if (!empty($report->money)) {
            foreach ($report->money as $m) {
                $label = strtoupper($m->label ?? '');
                $sys = number_format((float)($m->system ?? 0), 2);
                $ent = number_format((float)($m->entered ?? 0), 2);
                $var = fmtVar($m->variance ?? 0);

                // Wrap long mode names
                $lines = wrapText($label, 12);
                $printer->text(sprintf("%-12s%10s %10s %10s\n", $lines[0], $sys, $ent, $var));
                for ($i = 1; $i < count($lines); $i++) {
                    $printer->text(sprintf("%-12s\n", $lines[$i]));
                }
            }
        } else {
            $printer->text("  No payment data.\n");
        }
        printLine($printer, '=');

        // 2. Display items stock audit
        $printer->setEmphasis(true);
        $printer->text("DISPLAY ITEMS STOCK AUDIT\n");
        $printer->setEmphasis(false);
        printLine($printer, '-');

        $printer->text("Exp = Recv - Sold + Ref + Void\n");
        printLine($printer, '.');

        if (!empty($report->items)) {
            foreach ($report->items as $item) {
                $name = strtoupper($item->name ?? 'Item');
                $size = strtoupper($item->size ?? '');
                $label = $size !== '' ? $name . ' (' . $size . ')' : $name;

                $received = (float)($item->received ?? 0);
                $sold = (float)($item->sold ?? 0);
                $refund = (float)($item->refund ?? 0);
                $void = (float)($item->void ?? 0);
                $expected = (float)($item->expected ?? 0);
                $counted = (float)($item->counted ?? 0);
                $variance = (float)($item->variance ?? 0);

                // Item name (wrapped, indented)
                foreach (wrapText($label, 42) as $nameLine) {
                    $printer->text("  " . $nameLine . "\n");
                }

                // Numbers row: Rcvd Sold Ref Void Exp Counted Var
                $printer->text(sprintf(
                    "  R:%-5s S:%-5s F:%-5s V:%-5s E:%-6s C:%-6s Var:%s\n",
                    rtrim(rtrim(number_format($received, 2), '0'), '.'),
                    rtrim(rtrim(number_format($sold, 2), '0'), '.'),
                    rtrim(rtrim(number_format($refund, 2), '0'), '.'),
                    rtrim(rtrim(number_format($void, 2), '0'), '.'),
                    rtrim(rtrim(number_format($expected, 2), '0'), '.'),
                    rtrim(rtrim(number_format($counted, 2), '0'), '.'),
                    fmtVar($variance)
                ));
                printLine($printer, '.');
            }
        } else {
            $printer->text("  No display items recorded.\n");
            printLine($printer, '-');
        }

        // Totals
        if (!empty($report->totals)) {
            $t = $report->totals;
            printLine($printer, '=');
            $printer->setEmphasis(true);
            $printer->text("TOTALS\n");
            $printer->setEmphasis(false);
            printLine($printer, '-');
            printRow($printer, "Received:", rtrim(rtrim(number_format((float)($t->received ?? 0), 2), '0'), '.'));
            printRow($printer, "Sold:", rtrim(rtrim(number_format((float)($t->sold ?? 0), 2), '0'), '.'));
            printRow($printer, "Refund:", rtrim(rtrim(number_format((float)($t->refund ?? 0), 2), '0'), '.'));
            printRow($printer, "Void:", rtrim(rtrim(number_format((float)($t->void ?? 0), 2), '0'), '.'));
            printRow($printer, "Expected:", rtrim(rtrim(number_format((float)($t->expected ?? 0), 2), '0'), '.'));
            printRow($printer, "Counted:", rtrim(rtrim(number_format((float)($t->counted ?? 0), 2), '0'), '.'));
            $printer->setEmphasis(true);
            printRow($printer, "VARIANCE:", fmtVar($t->variance ?? 0));
            $printer->setEmphasis(false);
        }

        printLine($printer, '=');
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("\n*** END OF AUDIT REPORT ***\n\n");
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        error_log("Shift Audit Report Printer Error: " . $e->getMessage());
    }
}

echo json_encode(['status' => true, 'message' => 'Shift audit report sent to printer.']);
