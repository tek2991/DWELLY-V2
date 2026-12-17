<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Tek2991\Accounting\Models\Bill;
use Tek2991\Accounting\Models\Invoice;
use Tek2991\Accounting\Models\Payment;
use Tek2991\Accounting\Services\InvoiceService;

use App\Domain\Finance\Services\RentBillingService;
use App\Domain\Agreement\Models\TenancyAgreement;

class BillingDocumentController extends Controller
{
    public function streamDemandNotice(Invoice $invoice, RentBillingService $rentBillingService)
    {
        $category = \App\Domain\Finance\Services\BillingPropertyResolver::categorizeInvoice($invoice);
        if ($category['key'] !== 'rent' && $invoice->reference_type !== TenancyAgreement::class) {
            return $this->downloadInvoice($invoice, app(InvoiceService::class), $rentBillingService);
        }

        $filePath = $rentBillingService->generateAndStoreDemandPdf($invoice);

        return response()->file($filePath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Rent-Demand-' . $invoice->invoice_number . '.pdf"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function streamOwnerPayoutStatement(\App\Domain\Finance\Models\OwnerPayout $payout, \App\Domain\Finance\Services\OwnerPayoutService $ownerPayoutService)
    {
        $filePath = $ownerPayoutService->generateAndStorePayoutPdf($payout);

        return response()->file($filePath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Owner-Payout-' . $payout->id . '.pdf"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function downloadInvoice(Invoice $invoice, InvoiceService $invoiceService, RentBillingService $rentBillingService)
    {
        $category = \App\Domain\Finance\Services\BillingPropertyResolver::categorizeInvoice($invoice);
        if ($category['key'] === 'rent' || $invoice->reference_type === TenancyAgreement::class) {
            return $this->streamDemandNotice($invoice, $rentBillingService);
        }

        $invoice->loadMissing(['items.tax', 'items.item', 'contact', 'branch']);
        $view = view()->exists('pdf.invoice') ? 'pdf.invoice' : (view()->exists('accounting::pdf.invoice') ? 'accounting::pdf.invoice' : 'pdf.invoice');
        $pdf = Pdf::loadView($view, ['invoice' => $invoice]);
        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Invoice-' . $invoice->invoice_number . '.pdf"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function downloadReceipt(Invoice $invoice, Payment $payment)
    {
        $invoice->loadMissing(['contact']);
        $pdf = Pdf::loadView('pdf.invoice_receipt', [
            'invoice' => $invoice,
            'payment' => $payment,
        ]);
        return $pdf->stream("Receipt-{$payment->id}.pdf");
    }

    public function downloadMaintenancePaymentReceipt(\App\Domain\Maintenance\Models\MaintenancePayment $maintenancePayment)
    {
        $maintenancePayment->loadMissing([
            'maintenanceRequest.property',
            'maintenanceRequest.mou.opportunity',
            'maintenanceRequest.opportunity',
            'clientQuote',
            'party',
            'paymentAccount',
            'invoice',
            'branch',
        ]);

        $pdf = Pdf::loadView('pdf.maintenance_payment_receipt', [
            'payment' => $maintenancePayment,
        ]);

        return $pdf->stream("Receipt-{$maintenancePayment->receipt_number}.pdf");
    }

    public function downloadBill(Bill $bill)
    {
        $bill->loadMissing(['items', 'contact']);
        $view = view()->exists('accounting::pdf.bill') ? 'accounting::pdf.bill' : 'pdf.bill';
        $pdf = Pdf::loadView($view, ['bill' => $bill]);
        return $pdf->stream("Bill-{$bill->bill_number}.pdf");
    }

    public function streamQuotation(\App\Domain\Maintenance\Models\MaintenanceClientQuote $quote)
    {
        $mediaId = request()->query('media_id');
        $media = $mediaId
            ? $quote->media()->find($mediaId)
            : ($quote->getMedia('generated_quote_pdf')->last() ?? $quote->getFirstMedia('quote_pdf'));

        if ($media && file_exists($media->getPath())) {
            return response()->file($media->getPath(), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $media->file_name . '"',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        $quote->loadMissing(['maintenanceRequest.property', 'maintenanceRequest.owner', 'maintenanceRequest.tenant', 'items']);
        $pdf = Pdf::loadView('pdf.maintenance_quotation', [
            'quote' => $quote,
            'ticket' => $quote->maintenanceRequest,
        ]);
        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$quote->quote_number}.pdf\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function downloadQuotation(\App\Domain\Maintenance\Models\MaintenanceClientQuote $quote)
    {
        $mediaId = request()->query('media_id');
        $media = $mediaId
            ? $quote->media()->find($mediaId)
            : ($quote->getMedia('generated_quote_pdf')->last() ?? $quote->getFirstMedia('quote_pdf'));

        if ($media && file_exists($media->getPath())) {
            return response()->download($media->getPath(), $media->file_name, [
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        $quote->loadMissing(['maintenanceRequest.property', 'maintenanceRequest.owner', 'maintenanceRequest.tenant', 'items']);
        $pdf = Pdf::loadView('pdf.maintenance_quotation', [
            'quote' => $quote,
            'ticket' => $quote->maintenanceRequest,
        ]);
        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$quote->quote_number}.pdf\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function streamWorkOrder(\App\Domain\Maintenance\Models\MaintenanceVendorQuote $vendorQuote)
    {
        $media = $vendorQuote->getFirstMedia('work_order_letter_pdf') ?? $vendorQuote->getFirstMedia('work_order_pdf');

        if (! $media) {
            $media = app(\App\Domain\Maintenance\Services\MaintenanceWorkOrderPdfService::class)->generatePdf($vendorQuote);
        }

        if ($media && file_exists($media->getPath())) {
            return response()->file($media->getPath(), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $media->file_name . '"',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        abort(404, 'Work Order PDF not found.');
    }

    public function downloadWorkOrder(\App\Domain\Maintenance\Models\MaintenanceVendorQuote $vendorQuote)
    {
        $media = $vendorQuote->getFirstMedia('work_order_letter_pdf') ?? $vendorQuote->getFirstMedia('work_order_pdf');

        if (! $media) {
            $media = app(\App\Domain\Maintenance\Services\MaintenanceWorkOrderPdfService::class)->generatePdf($vendorQuote);
        }

        if ($media && file_exists($media->getPath())) {
            return response()->download($media->getPath(), $media->file_name, [
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        abort(404, 'Work Order PDF not found.');
    }
}
