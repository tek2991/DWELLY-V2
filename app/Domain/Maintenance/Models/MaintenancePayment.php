<?php

namespace App\Domain\Maintenance\Models;

use App\Domain\Party\Models\Party;
use App\Domain\Shared\Models\DomainModel;
use App\Domain\Shared\Traits\BelongsToBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Tek2991\Accounting\Models\Account;
use Tek2991\Accounting\Models\Invoice;
use Tek2991\Accounting\Models\Payment;
use Tek2991\Accounting\Models\Transaction;

class MaintenancePayment extends DomainModel
{
    use BelongsToBranch, SoftDeletes;

    protected $table = 'maintenance_payments';

    protected $fillable = [
        'branch_id',
        'maintenance_request_id',
        'maintenance_client_quote_id',
        'party_id',
        'receipt_number',
        'amount',
        'payment_date',
        'payment_account_id',
        'payment_method',
        'reference',
        'notes',
        'transaction_id',
        'invoice_id',
        'payment_id',
        'recorded_by_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
    ];

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }

    public function clientQuote(): BelongsTo
    {
        return $this->belongsTo(MaintenanceClientQuote::class, 'maintenance_client_quote_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function invoicePayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    public function isLinkedToInvoice(): bool
    {
        return filled($this->invoice_id);
    }
}
