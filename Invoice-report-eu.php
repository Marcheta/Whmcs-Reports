<?php

use WHMCS\Carbon;
use WHMCS\Database\Capsule;

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

$reportdata["title"] = "Invoices";

$filterfields = [
    'globalcompanyname' => 'Dodavatel',
    'id' => 'ID',
    'userid' => 'User ID',
    'clientname' => 'Klient',
    'companyname' => 'Odberatel',
    'ic'   => 'Ič',
    'dic'   => 'Dič',
    'address'     => 'Adresa',
    'invoicenum' => 'Doklad cislo',
    'transaction_id' => 'Variabilni symbol',
    'item_description' => 'Polozka',
    'date' => 'Datum vystaveni',
    'duedate' => 'Datum splatnosti',
    'datepaid' => 'Datum zdat. pln.',
    'date_refunded' => 'Date Refunded',
    'date_cancelled' => 'Date Cancelled',
    'subtotal' => 'Mezisoucet',
    'credit' => 'Credit',
    'tax' => 'Tax',
    'tax2' => 'Tax2',
    'total' => 'Total',
    'taxrate' => 'Tax Rate',
    'taxrate2' => 'Tax Rate 2',
    'status' => 'Stav',
    'paymentmethod' => 'Platebni Metoda',
    'notes' => 'Notes',
];

$dateRangeFields = [
    'date' => 'Creation Date',
    'duedate' => 'Due Date',
    'datepaid' => 'Date Paid',
    'date_refunded' => 'Date Refunded',
    'date_cancelled' => 'Date Cancelled',
];

$removedDateRangeFields = array_diff($filterfields, $dateRangeFields);

$reportdata["description"] = $reportdata["headertext"] = '';

$incfields = $whmcs->get_req_var('incfields');
$filterfield = $whmcs->get_req_var('filterfield');
$filtertype = $whmcs->get_req_var('filtertype');
$filterq = $whmcs->get_req_var('filterq');

$createDateRange = App::getFromRequest('createDateRange');
$dueDateRange = App::getFromRequest('dueDateRange');
$datePaidRange = App::getFromRequest('datePaidRange');
$dateRefundedRange = App::getFromRequest('dateRefundedRange');
$dateCancelledRange = App::getFromRequest('dateCancelledRange');

if (!is_array($incfields)) $incfields = [];
if (!is_array($filterfield)) $filterfield = [];
if (!is_array($filtertype)) $filtertype = [];
if (!is_array($filterq)) $filterq = [];

// --- HEADER FORM ---
if (!$print) {
    $reportdata["description"] = "This report can be used to generate a custom export of invoices by applying up to 5 filters. CSV Export is available via the Tools menu.";

    $reportdata["headertext"] = '<form method="post" action="reports.php?report=' . $report . '">
<table class="form" width="100%" border="0" cellspacing="2" cellpadding="3">
<tr><td width="20%" class="fieldlabel">Fields to Include</td><td class="fieldarea"><table width="100%"><tr>';
    $i=0;
    foreach ($filterfields as $k => $v) {
        $reportdata["headertext"] .= '<td width="20%"><input type="checkbox" name="incfields[]" value="' . $k . '" id="fd' . $k . '"';
        if (in_array($k, $incfields)) $reportdata["headertext"] .= ' checked';
        $reportdata["headertext"] .= ' /> <label for="fd' . $k . '">' . $v . '</label></td>';
        $i++;
        if (($i%5) == 0) $reportdata["headertext"] .= '</tr><tr>';
    }
    $reportdata["headertext"] .= '</tr></table></td></tr>';

    for ($i = 1; $i <= 5; $i ++) {
        $reportdata["headertext"] .= '<tr><td width="20%" class="fieldlabel">Filter ' . $i . '</td><td class="fieldarea"><select name="filterfield[' . $i . ']" class="form-control select-inline"><option value="">None</option>';
        foreach ($removedDateRangeFields as $k => $v) {
            $reportdata["headertext"] .= '<option value="' . $k . '"';
            if (isset($filterfield[$i]) && $filterfield[$i] == $k) $reportdata["headertext"] .= ' selected';
            $reportdata["headertext"] .= '>' . $v . '</option>';
        }
        $reportdata["headertext"] .= '</select> <select name="filtertype[' . $i . ']" class="form-control select-inline">'
            . '<option value="=">Exact Match</option><option value="like"';
        if (isset($filtertype[$i]) && $filtertype[$i] == "like") $reportdata["headertext"] .= ' selected';
        $reportdata["headertext"] .= '>Containing</option><option value="notnull"';
        if (isset($filtertype[$i]) && $filtertype[$i] == "notnull") $reportdata["headertext"] .= ' selected';
        $reportdata["headertext"] .= '>Not Empty</option></select>'
            . ' <input type="text" name="filterq[' . $i . ']" class="form-control input-inline input-250" value="' . (isset($filterq[$i]) ? $filterq[$i] : '') . '" /></td></tr>';
    }

    // Date Ranges
    foreach (['createDateRange' => 'Creation', 'dueDateRange' => 'Due', 'datePaidRange' => 'Paid', 'dateRefundedRange' => 'Refunded', 'dateCancelledRange' => 'Cancelled'] as $key => $label) {
        $val = ${$key};
        $reportdata["headertext"] .= <<<HTML
        <tr>
            <td width="20%" class="fieldlabel">{$label} Date Range</td>
            <td class="fieldarea">
                <div class="form-group date-picker-prepend-icon">
                    <label for="inputFilterDate" class="field-icon">
                        <i class="fal fa-calendar-alt"></i>
                    </label>
                    <input id="inputFilterDate" type="text" name="{$key}" value="{$val}" class="form-control date-picker-search" />
                </div>
            </td>
        </tr>
HTML;
    }

    $reportdata["headertext"] .= '</table><p align="center"><input type="submit" value="Filter" class="btn btn-primary"/></p></form>';
}

// --- QUERY BUILD ---
if (count($incfields)) {

    $query = Capsule::table('tblinvoices');

    // Filters
    foreach ($filterfield as $i => $val) {
        if ($val && array_key_exists($val, $filterfields)) {
            // Speciální handling pro "Not Empty" filtr
            if ($filtertype[$i] == 'notnull') {
                if ($val == 'transaction_id') {
                    $query->whereNotNull('ta.transid')->where('ta.transid', '!=', '');
                } elseif ($val == 'clientname') {
                    $query->whereRaw("concat(tblclients.firstname,' ',tblclients.lastname) IS NOT NULL AND concat(tblclients.firstname,' ',tblclients.lastname) != ''");
                } elseif ($val == 'companyname') {
                    $query->whereNotNull('tblclients.companyname')->where('tblclients.companyname', '!=', '');
                } elseif ($val == 'ic') {
                    $query->whereNotNull('iccf.value')->where('iccf.value', '!=', '');
                } elseif ($val == 'dic') {
                    $query->whereNotNull('diccf.value')->where('diccf.value', '!=', '');
                } elseif ($val == 'address') {
                    $query->whereRaw("concat(tblclients.address1,' ',tblclients.city,' ',tblclients.postcode,' ',tblclients.country) IS NOT NULL AND concat(tblclients.address1,' ',tblclients.city,' ',tblclients.postcode,' ',tblclients.country) != ''");
                } else {
                    $query->whereNotNull("tblinvoices.{$val}")->where("tblinvoices.{$val}", '!=', '');
                }
            } else {
                // Standardní filtry
                if ($filtertype[$i] == 'like') $filterq[$i] = "%{$filterq[$i]}%";

                if ($val == 'clientname') {
                    $query->whereRaw("concat(tblclients.firstname,' ',tblclients.lastname) {$filtertype[$i]} '{$filterq[$i]}'");
                } elseif ($val == 'companyname') {
                    $query->where("tblclients.companyname", $filtertype[$i], $filterq[$i]);
                } elseif ($val == 'ic') {
                    $query->where('iccf.value', $filtertype[$i], $filterq[$i]);
                } elseif ($val == 'dic') {
                    $query->where('diccf.value', $filtertype[$i], $filterq[$i]);
                } elseif ($val == 'address') {
                    $query->whereRaw("concat(tblclients.address1,' ',tblclients.city,' ',tblclients.postcode,' ',tblclients.country) {$filtertype[$i]} '{$filterq[$i]}'");
                } else {
                    $query->where("tblinvoices.{$val}", $filtertype[$i], $filterq[$i]);
                }
            }
        }
    }

    // --- SELECT FIELDS ---
    foreach ($incfields as $fieldname) {
        if (array_key_exists($fieldname, $filterfields)) {
            $reportdata["tableheadings"][] = $filterfields[$fieldname];

            switch ($fieldname) {
                case 'globalcompanyname':
                    // This will be added after query execution
                    break;
                case 'clientname':
                    $query->addSelect(Capsule::raw("concat(tblclients.firstname,' ',tblclients.lastname) as clientname"));
                    break;
                case 'companyname':
                    $query->addSelect("tblclients.companyname");
                    break;
                case 'ic':
                    $query->addSelect('iccf.value as ic');
                    break;
                case 'dic':
                    $query->addSelect('diccf.value as dic');
                    break;
                case 'address':
                    $query->addSelect(Capsule::raw("concat(tblclients.address1, ', ', tblclients.city, ' ', tblclients.postcode, ', ', tblclients.country) as address"));
                    break;
                case 'item_description':
                    $query->addSelect('ii.item_description');
                    break;
                case 'transaction_id':
                    $query->addSelect('ta.transid as transaction_id');
                    break;
                default:
                    $query->addSelect("tblinvoices.{$fieldname}");
            }
        }
    }

    // --- DATE FILTERS ---
    foreach (['date' => $createDateRange, 'duedate' => $dueDateRange, 'datepaid' => $datePaidRange, 'date_refunded' => $dateRefundedRange, 'date_cancelled' => $dateCancelledRange] as $col => $range) {
        if ($range) {
            $dateRange = Carbon::parseDateRangeValue($range);
            $query->whereBetween("tblinvoices.{$col}", [$dateRange['from']->toDateTimeString(), $dateRange['to']->toDateTimeString()]);
        }
    }

    // --- SUBQUERY: GROUP_CONCAT ITEMS ---
    $subItems = Capsule::table('tblinvoiceitems')
        ->select('invoiceid', Capsule::raw("REPLACE(REPLACE(GROUP_CONCAT(description SEPARATOR '; '), '\n', ' '), '\r', ' ') as item_description"))
        ->groupBy('invoiceid');

    // --- JOINs ---
    $results = $query
        ->join('tblclients', 'tblclients.id', '=', 'tblinvoices.userid')
        ->leftJoinSub($subItems, 'ii', function($join) {
            $join->on('ii.invoiceid', '=', 'tblinvoices.id');
        })
        ->leftJoin('tblcustomfieldsvalues as iccf', function ($join) {
            $join->on('iccf.relid', '=', 'tblclients.id')
                 ->whereIn('iccf.fieldid', function ($q) {
                     $q->select('id')->from('tblcustomfields')->where('fieldname','IČ')->where('type','client');
                 });
        })
        ->leftJoin('tblcustomfieldsvalues as diccf', function ($join) {
            $join->on('diccf.relid', '=', 'tblclients.id')
                 ->whereIn('diccf.fieldid', function ($q) {
                     $q->select('id')->from('tblcustomfields')->where('fieldname','DIČ')->where('type','client');
                 });
        })
        ->leftJoin('tblaccounts as ta', 'ta.invoiceid', '=', 'tblinvoices.id')
        ->get()
        ->all();
    
    // --- GET GLOBAL COMPANY NAME ---
    $globalCompanyName = Capsule::table('tblconfiguration')
        ->where('setting', 'CompanyName')
        ->value('value');

    // --- ITERATE RESULTS ---
    foreach ($results as $result) {
        $result = (array)$result;

        if (isset($result['paymentmethod'])) {
            $result['paymentmethod'] = $gateways->getDisplayName($result['paymentmethod']);
        }

        // Přidání globálního názvu firmy jako první položky pokud je v incfields
        if (in_array('globalcompanyname', $incfields)) {
            $result = array_merge(['globalcompanyname' => $globalCompanyName], $result);
        }

        // Odstranění znaků nového řádku ze všech hodnot
        foreach ($result as $key => $value) {
            if (is_string($value)) {
                $result[$key] = str_replace(["\r\n", "\r", "\n"], ' ', $value);
            }
        }

        $reportdata["tablevalues"][] = $result;
    }
}
