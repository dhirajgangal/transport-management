# SaaS Billing Records

Platform invoices/payments are **not** posted to tenant COA journals.

## Records

- `saas_invoices` + `saas_invoice_lines` — price/currency snapshots  
- `saas_payment_attempts` — provider reference, amount, status  
- `saas_payment_provider_events` — deduplicated provider events  

Money uses BCMath/`Money` helpers.

## Production workers

```powershell
php artisan schedule:work
php artisan queue:work
php artisan saas:process-subscription-states
```

Hourly schedule registered in `bootstrap/app.php`. Reminder channels are log-only in automated tests.
