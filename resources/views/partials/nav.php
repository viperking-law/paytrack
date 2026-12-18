<?php

use App\Helpers\Csrf;
use App\Helpers\View;
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand fw-bold" href="/dashboard"><i class="bi bi-receipt-cutoff me-2"></i>PayTrack</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#ptNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="ptNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="/dashboard">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="/customers">Customers</a></li>
                <li class="nav-item"><a class="nav-link" href="/invoices">Invoices</a></li>
                <li class="nav-item"><a class="nav-link" href="/payments">Payments</a></li>
                <li class="nav-item"><a class="nav-link" href="/reminders">Reminders</a></li>
                <li class="nav-item"><a class="nav-link" href="/reports">Reports</a></li>
                <li class="nav-item"><a class="nav-link" href="/uploads">Documents</a></li>
                <li class="nav-item"><a class="nav-link" href="/settings/business">Business</a></li>
                <li class="nav-item"><a class="nav-link" href="/settings/vat">VAT Profile</a></li>
                <li class="nav-item"><a class="nav-link" href="/subscription">Subscription</a></li>
            </ul>
            <div class="d-flex align-items-center gap-3 text-light">
                <a class="text-light text-decoration-none small" href="/settings/profile"><?= View::e((string) ($_SESSION['user_name'] ?? '')) ?></a>
                <form method="post" action="/logout" class="m-0">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-outline-light btn-sm">Sign out</button>
                </form>
            </div>
        </div>
    </div>
</nav>
