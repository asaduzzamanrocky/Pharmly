<?php

/*
| What each role may do, written out for the Roles and Permissions pages. This is documentation of the rules that are
| enforced by the policies (app/Policies) and the routes; keep it in step when a policy changes. Roles are fixed: there is no
| editable permission set.
*/
return [
    'summaries' => [
        'Admin' => 'Everything, including staff, branches, settings and reports. The only role that can change staff accounts.',
        'Manager' => 'Runs the shop: purchasing, prices, expenses, reports, refunds, returns, approvals and dues. Cannot change staff or branches.',
        'Pharmacist' => 'Dispenses and sells, verifies prescriptions, handles online orders and stock. No money reports or purchasing decisions.',
        'Cashier' => 'Sells at the counter, takes customer payments, opens and closes their cash shift.',
        'Delivery' => 'Sees online orders and marks them delivered.',
    ],

    // what => roles that can do it
    'matrix' => [
        'Sell at the POS' => ['Admin', 'Manager', 'Pharmacist', 'Cashier'],
        'Give a discount above the shop limit' => ['Admin', 'Manager'],
        'Sell controlled medicines' => ['Admin', 'Manager', 'Pharmacist'],
        'Return a sale (refund)' => ['Admin', 'Manager'],
        'Open and close a cash register shift' => ['Admin', 'Manager', 'Pharmacist', 'Cashier'],
        'See batches, stock and expiry' => ['Admin', 'Manager', 'Pharmacist'],
        'Receive stock and write off expired stock' => ['Admin', 'Manager', 'Pharmacist'],
        'Create and send purchase orders, receive goods' => ['Admin', 'Manager'],
        'Return stock to a supplier, pay suppliers' => ['Admin', 'Manager'],
        'Customers and doctors' => ['Admin', 'Manager', 'Pharmacist', 'Cashier'],
        'Sell on account and take customer dues payments' => ['Admin', 'Manager', 'Pharmacist', 'Cashier'],
        'Expenses' => ['Admin', 'Manager'],
        'Reports (sales, profit, VAT, dues)' => ['Admin', 'Manager'],
        'Stock, expiry and controlled-drug reports' => ['Admin', 'Manager', 'Pharmacist'],
        'Online orders: view' => ['Admin', 'Manager', 'Pharmacist', 'Delivery'],
        'Online orders: confirm, pack, ship, cancel' => ['Admin', 'Manager', 'Pharmacist'],
        'Online orders: mark delivered' => ['Admin', 'Manager', 'Pharmacist', 'Delivery'],
        'Online orders: record a refund' => ['Admin', 'Manager'],
        'Verify prescriptions' => ['Admin', 'Pharmacist'],
        'See prescriptions' => ['Admin', 'Manager', 'Pharmacist'],
        'Agent Inbox: see proposals' => ['Admin', 'Manager', 'Pharmacist'],
        'Agent Inbox: approve reorder and expiry proposals' => ['Admin', 'Manager'],
        'Agent Inbox: approve prescription and chat proposals' => ['Admin', 'Manager', 'Pharmacist'],
        'Stock transfers: request' => ['Admin', 'Manager', 'Pharmacist'],
        'Stock transfers: approve (sending branch)' => ['Admin', 'Manager'],
        'Business settings' => ['Admin', 'Manager'],
        'Branches and staff accounts' => ['Admin'],
        'See staff accounts and roles' => ['Admin', 'Manager'],
    ],
];
