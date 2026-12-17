<?php

namespace App\Domain\Maintenance\Services;

use App\Domain\Maintenance\Enums\PayerType;
use App\Domain\Maintenance\Models\MaintenancePayment;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Mou\Models\Mou;
use App\Domain\Party\Models\Party;
use Illuminate\Support\Facades\DB;
use Tek2991\Accounting\Enums\AccountType;
use Tek2991\Accounting\Enums\InvoiceStatus;
use Tek2991\Accounting\Enums\ReportingClass;
use Tek2991\Accounting\Enums\TransactionType;
use Tek2991\Accounting\Facades\Accounting;
use Tek2991\Accounting\Models\Account;
use Tek2991\Accounting\Models\Invoice;
use Tek2991\Accounting\Services\InvoiceService;
use Tek2991\Accounting\Services\TransactionService;

class MaintenancePaymentService
{
    public function __construct(
        protected InvoiceService $invoiceService,
        protected TransactionService $transactionService,
    ) {}

    /**
     * Record a payment towards a maintenance request (before or after client invoice generation).
     */
    public function recordPayment(MaintenanceRequest $request, array $data): MaintenancePayment
    {
        if ($request->is_direct_vendor || (bool) $request->payer_type?->isDwellyAbsorbed()) {
            throw new \InvalidArgumentException("Cannot record client payment for direct or Dwelly-absorbed maintenance ticket (#{$request->ticket_number}).");
        }

        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Payment amount must be greater than zero.');
        }

        return DB::transaction(function () use ($request, $data, $amount): MaintenancePayment {
            $request = MaintenanceRequest::lockForUpdate()->findOrFail($request->id);
            $party = $this->resolvePayerParty($request, $data['party_id'] ?? null);
            $paymentAccountId = (int) ($data['payment_account_id'] ?? $data['bank_account_id'] ?? Accounting::getDefaultBankAccountId());
            $paymentDate = $data['payment_date'] ?? now()->toDateString();
            $paymentMethod = $data['payment_method'] ?? 'bank_transfer';
            $reference = $data['reference'] ?? null;
            $notes = $data['notes'] ?? null;
            $quoteId = $data['maintenance_client_quote_id'] ?? $request->current_client_quote_id;
            $receiptNumber = $this->generateReceiptNumber();

            $invoice = $this->resolveTargetInvoice($request, $party);

            if ($invoice) {
                $invoicePayment = $this->invoiceService->recordPayment($invoice, [
                    'amount' => $amount,
                    'payment_account_id' => $paymentAccountId,
                    'payment_date' => $paymentDate,
                    'payment_method' => $paymentMethod,
                    'reference' => $reference ?: $receiptNumber,
                    'notes' => $notes ?: "Maintenance payment {$receiptNumber} for #{$request->ticket_number}",
                ]);

                return MaintenancePayment::create([
                    'branch_id' => $request->branch_id,
                    'maintenance_request_id' => $request->id,
                    'maintenance_client_quote_id' => $quoteId,
                    'party_id' => $party->id,
                    'receipt_number' => $receiptNumber,
                    'amount' => $amount,
                    'payment_date' => $paymentDate,
                    'payment_account_id' => $paymentAccountId,
                    'payment_method' => $paymentMethod,
                    'reference' => $reference,
                    'notes' => $notes,
                    'transaction_id' => $invoicePayment->transaction_id,
                    'invoice_id' => $invoice->id,
                    'payment_id' => $invoicePayment->id,
                    'recorded_by_id' => auth()->id(),
                ]);
            }

            $clearingAccount = $this->getOrCreateAdvanceLiabilityAccount();
            $transaction = $this->transactionService->createTransaction([
                'branch_id' => $request->branch_id,
                'posted_at' => $paymentDate,
                'description' => "Maintenance payment {$receiptNumber} for #{$request->ticket_number}",
                'type' => TransactionType::PaymentIn,
                'reference' => $receiptNumber,
                'reviewed' => false,
                'pending' => false,
            ], [
                [
                    'account_id' => $paymentAccountId,
                    'type' => 'debit',
                    'amount' => $amount,
                    'description' => "Maintenance payment {$receiptNumber} ({$party->display_name})",
                ],
                [
                    'account_id' => $clearingAccount->id,
                    'type' => 'credit',
                    'amount' => $amount,
                    'description' => "Uninvoiced maintenance receipt {$receiptNumber} for #{$request->ticket_number}",
                ],
            ]);

            return MaintenancePayment::create([
                'branch_id' => $request->branch_id,
                'maintenance_request_id' => $request->id,
                'maintenance_client_quote_id' => $quoteId,
                'party_id' => $party->id,
                'receipt_number' => $receiptNumber,
                'amount' => $amount,
                'payment_date' => $paymentDate,
                'payment_account_id' => $paymentAccountId,
                'payment_method' => $paymentMethod,
                'reference' => $reference,
                'notes' => $notes,
                'transaction_id' => $transaction->id,
                'invoice_id' => null,
                'payment_id' => null,
                'recorded_by_id' => auth()->id(),
            ]);
        });
    }

    /**
     * Link any uninvoiced maintenance payments to a newly generated full-amount Invoice.
     */
    public function linkUnlinkedPaymentsToInvoice(MaintenanceRequest $request, Invoice $invoice, Party $party): void
    {
        if (! in_array($invoice->status, [InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid], true)) {
            return;
        }

        $unlinked = MaintenancePayment::where('maintenance_request_id', $request->id)
            ->whereNull('invoice_id')
            ->where('party_id', $party->id)
            ->orderBy('payment_date')
            ->orderBy('created_at')
            ->get();

        if ($unlinked->isEmpty()) {
            return;
        }

        $clearingAccount = $this->getOrCreateAdvanceLiabilityAccount();

        foreach ($unlinked as $mp) {
            $invoice->refresh();
            $remainingBalance = round((float) $invoice->balance_due, 2);
            if ($remainingBalance <= 0) {
                break;
            }

            $applyAmount = min((float) $mp->amount, $remainingBalance);
            $invoicePayment = $this->invoiceService->recordPayment($invoice, [
                'amount' => $applyAmount,
                'payment_account_id' => $clearingAccount->id,
                'payment_date' => $mp->payment_date->toDateString(),
                'payment_method' => $mp->payment_method ?? 'bank_transfer',
                'reference' => $mp->reference ?: $mp->receipt_number,
                'notes' => $mp->notes ?: "Pre-invoice payment {$mp->receipt_number} applied to {$invoice->invoice_number}",
            ]);

            $mp->update([
                'invoice_id' => $invoice->id,
                'payment_id' => $invoicePayment->id,
            ]);
        }
    }

    public function resolvePayerParty(MaintenanceRequest $request, ?string $partyId = null): Party
    {
        if ($partyId) {
            return Party::findOrFail($partyId);
        }

        $party = $request->payer_type === PayerType::TENANT
            ? ($request->tenant ?? $request->owner)
            : ($request->owner ?? $request->tenant);

        if (! $party) {
            $party = $request->opportunity?->ownerParty
                ?? $request->mou?->party
                ?? $request->property?->owner;
        }

        if (! $party && $request->property_id) {
            $mouPartyId = Mou::where('property_id', $request->property_id)
                ->whereNotNull('party_id')
                ->latest()
                ->value('party_id');
            if ($mouPartyId) {
                $party = Party::find($mouPartyId);
            }
        }

        if (! $party) {
            throw new \InvalidArgumentException("Cannot record payment: No paying party is resolved for maintenance ticket #{$request->ticket_number}.");
        }

        return $party;
    }

    protected function resolveTargetInvoice(MaintenanceRequest $request, Party $party): ?Invoice
    {
        $candidates = collect([
            $request->owner_invoice_id ? Invoice::find($request->owner_invoice_id) : null,
            $request->tenant_invoice_id ? Invoice::find($request->tenant_invoice_id) : null,
        ])->filter(fn (?Invoice $inv) => $inv
            && in_array($inv->status, [InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid], true)
            && (float) $inv->balance_due > 0);

        if ($candidates->isEmpty()) {
            return null;
        }

        if ($request->tenant_id && $party->id === $request->tenant_id && $request->tenant_invoice_id) {
            $tenantInv = $candidates->firstWhere('id', (int) $request->tenant_invoice_id);
            if ($tenantInv) {
                return $tenantInv;
            }
        }

        if ($request->owner_id && $party->id === $request->owner_id && $request->owner_invoice_id) {
            $ownerInv = $candidates->firstWhere('id', (int) $request->owner_invoice_id);
            if ($ownerInv) {
                return $ownerInv;
            }
        }

        return $candidates->first();
    }

    public function getOrCreateAdvanceLiabilityAccount(): Account
    {
        return Account::where('type', AccountType::Liability)
            ->where('name', 'Maintenance Customer Advances')
            ->first()
            ?? Account::create([
                'code' => '2150',
                'name' => 'Maintenance Customer Advances',
                'type' => AccountType::Liability,
                'reporting_class' => ReportingClass::CurrentLiability,
                'description' => 'Pre-invoice payments collected from owners/tenants towards maintenance work',
                'archived' => false,
            ]);
    }

    public function generateReceiptNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "MNT-REC-{$year}-";

        $lastReceipt = MaintenancePayment::withTrashed()
            ->where('receipt_number', 'like', "{$prefix}%")
            ->orderByDesc('receipt_number')
            ->value('receipt_number');

        $nextSeq = $lastReceipt ? ((int) substr($lastReceipt, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
