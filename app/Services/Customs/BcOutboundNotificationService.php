<?php

namespace App\Services\Customs;

use App\Models\BcOutboundDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BcOutboundNotificationService
{
    public function notify(BcOutboundDocument $doc, string $event, ?int $actorId = null): void
    {
        if (! Schema::hasTable('alerts')) {
            return;
        }

        [$title, $message, $severity] = match ($event) {
            'SUBMITTED' => [
                "BC Keluar Menunggu Approval · {$doc->bc_number}",
                "Dokumen {$doc->bc_doc_type} untuk SJ #{$doc->delivery_order_id} siap diverifikasi EXIM.",
                'warning',
            ],
            'APPROVED' => [
                "BC Keluar Disetujui · {$doc->bc_number}",
                "Dokumen {$doc->bc_doc_type} ({$doc->bc_doc_number}) siap proses Release / Gate Out.",
                'info',
            ],
            'RELEASED' => [
                "Gate Out BC Keluar · {$doc->bc_number}",
                "Pengeluaran {$doc->total_cartons} karton / {$doc->total_qty} qty telah di-release.",
                'success',
            ],
            default => [
                "Update BC Keluar · {$doc->bc_number}",
                "Status dokumen saat ini: {$doc->status}.",
                'info',
            ],
        };

        $payload = [
            'title'      => $title,
            'message'    => $message,
            'module'     => 'bc_outbound',
            'severity'   => $severity,
            'action_url' => route('customs.outbound.index', ['highlight' => $doc->id]),
            'created_by' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('alerts', 'read_at')) {
            $payload['read_at'] = null;
        }

        DB::table('alerts')->insert($payload);
    }
}