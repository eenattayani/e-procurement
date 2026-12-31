<?php

namespace App\Support\Templates;

enum TemplateCode: string
{
    case AccountCreated = 'account_created';
    case PasswordChanged = 'password_changed';
    case MfaReset = 'mfa_reset';
    case ApiTokenCreated = 'api_token_created';
    case BackupProblem = 'backup_problem';
    case VendorSubmitted = 'vendor_submitted';
    case VendorRevisionRequested = 'vendor_revision_requested';
    case VendorActivated = 'vendor_activated';
    case VendorDeactivated = 'vendor_deactivated';
    case VendorDocumentSubmitted = 'vendor_document_submitted';
    case VendorDocumentReviewed = 'vendor_document_reviewed';
    case VendorDocumentExpiring = 'vendor_document_expiring';
    case VendorBankSubmitted = 'vendor_bank_submitted';
    case VendorBankChangeRequested = 'vendor_bank_change_requested';
    case VendorBankReviewed = 'vendor_bank_reviewed';
    case VendorBlacklisted = 'vendor_blacklisted';
    case VendorBlacklistEnded = 'vendor_blacklist_ended';
    case ApprovalRequested = 'approval_requested';
    case ApprovalOverdue = 'approval_overdue';
    case ApprovalDecided = 'approval_decided';
    case ApprovalDelegated = 'approval_delegated';
    case RfqInvited = 'rfq_invited';
    case EvaluatorAssigned = 'evaluator_assigned';
    case RfqExtended = 'rfq_extended';
    case RfqClosed = 'rfq_closed';
    case RfqEnded = 'rfq_ended';
    case RfqResult = 'rfq_result';
    case RfqQuestionAsked = 'rfq_question_asked';
    case RfqQuestionAnswered = 'rfq_question_answered';
    case BidReceived = 'bid_received';
    case ClarificationRequested = 'clarification_requested';
    case ClarificationAnswered = 'clarification_answered';
    case NegotiationInvited = 'negotiation_invited';
    case TenderInvited = 'tender_invited';
    case TenderPublished = 'tender_published';
    case TenderAanwijzing = 'tender_aanwijzing';
    case TenderAddendum = 'tender_addendum';
    case TenderOpeningRequested = 'tender_opening_requested';
    case TenderAnnounced = 'tender_announced';
    case TenderObjectionSubmitted = 'tender_objection_submitted';
    case TenderObjectionAnswered = 'tender_objection_answered';
    case TenderReevaluated = 'tender_reevaluated';
    case AanwijzingMinutes = 'aanwijzing_minutes';
    case OpeningMinutes = 'opening_minutes';
    case OrderSent = 'order_sent';
    case OrderRevising = 'order_revising';
    case OrderCancelled = 'order_cancelled';
    case OrderAcknowledged = 'order_acknowledged';
    case OrderDocument = 'order_document';
    case ContractActivated = 'contract_activated';
    case ContractAmended = 'contract_amended';
    case ContractExpiring = 'contract_expiring';
    case ContractTerminated = 'contract_terminated';
    case ReceiptPosted = 'receipt_posted';
    case ReceiptReturned = 'receipt_returned';
    case ReceiptCancelled = 'receipt_cancelled';
    case ReceiptMinutes = 'receipt_minutes';
    case InvoiceSubmitted = 'invoice_submitted';
    case InvoiceReturned = 'invoice_returned';
    case InvoiceRejected = 'invoice_rejected';
    case InvoiceApproved = 'invoice_approved';
    case InvoicePaid = 'invoice_paid';
    case OrderClosed = 'order_closed';
    case ReportExportReady = 'report_export_ready';
    case ReportExportFailed = 'report_export_failed';
    case ImportCompleted = 'import_completed';
    case ImportFailed = 'import_failed';

    public function label(): string
    {
        return match ($this) {
            self::AccountCreated => __('Akun baru dibuat'),
            self::PasswordChanged => __('Kata sandi diubah'),
            self::MfaReset => __('2FA direset admin'),
            self::ApiTokenCreated => __('Token API dibuat'),
            self::BackupProblem => __('Backup bermasalah'),
            self::VendorSubmitted => __('Pendaftaran vendor diajukan'),
            self::VendorRevisionRequested => __('Pendaftaran vendor perlu revisi'),
            self::VendorActivated => __('Vendor diaktifkan'),
            self::VendorDeactivated => __('Vendor dinonaktifkan'),
            self::VendorDocumentSubmitted => __('Dokumen vendor diperbarui'),
            self::VendorDocumentReviewed => __('Hasil pemeriksaan dokumen vendor'),
            self::VendorDocumentExpiring => __('Dokumen vendor akan kedaluwarsa'),
            self::VendorBankSubmitted => __('Rekening vendor menunggu verifikasi'),
            self::VendorBankChangeRequested => __('Perubahan rekening vendor diajukan'),
            self::VendorBankReviewed => __('Hasil verifikasi rekening vendor'),
            self::VendorBlacklisted => __('Vendor tidak dapat mengikuti pengadaan'),
            self::VendorBlacklistEnded => __('Blacklist vendor berakhir'),
            self::ApprovalRequested => __('Persetujuan diminta'),
            self::ApprovalOverdue => __('Persetujuan lewat batas waktu'),
            self::ApprovalDecided => __('Hasil persetujuan'),
            self::ApprovalDelegated => __('Delegasi persetujuan diterima'),
            self::RfqInvited => __('Undangan RFQ'),
            self::EvaluatorAssigned => __('Penugasan evaluator'),
            self::RfqExtended => __('Batas waktu penawaran diperpanjang'),
            self::RfqClosed => __('Penawaran siap dibuka'),
            self::RfqEnded => __('RFQ atau tender dihentikan'),
            self::RfqResult => __('Hasil RFQ'),
            self::RfqQuestionAsked => __('Pertanyaan peserta'),
            self::RfqQuestionAnswered => __('Jawaban pertanyaan peserta'),
            self::BidReceived => __('Tanda terima penawaran'),
            self::ClarificationRequested => __('Permintaan klarifikasi penawaran'),
            self::ClarificationAnswered => __('Klarifikasi dijawab'),
            self::NegotiationInvited => __('Undangan negosiasi harga'),
            self::TenderInvited => __('Undangan tender terbatas'),
            self::TenderPublished => __('Pengumuman tender terbuka'),
            self::TenderAanwijzing => __('Berita acara aanwijzing'),
            self::TenderAddendum => __('Addendum dokumen tender'),
            self::TenderOpeningRequested => __('Konfirmasi pembukaan diminta'),
            self::TenderAnnounced => __('Pengumuman pemenang tender'),
            self::TenderObjectionSubmitted => __('Sanggahan tender masuk'),
            self::TenderObjectionAnswered => __('Jawaban sanggahan'),
            self::TenderReevaluated => __('Hasil tender ditinjau ulang'),
            self::AanwijzingMinutes => __('PDF berita acara aanwijzing'),
            self::OpeningMinutes => __('PDF berita acara pembukaan'),
            self::OrderSent => __('PO dikirim ke vendor'),
            self::OrderRevising => __('PO sedang direvisi'),
            self::OrderCancelled => __('PO dibatalkan'),
            self::OrderAcknowledged => __('PO dikonfirmasi vendor'),
            self::OrderDocument => __('PDF Purchase Order'),
            self::ContractActivated => __('Kontrak berlaku'),
            self::ContractAmended => __('Addendum kontrak berlaku'),
            self::ContractExpiring => __('Kontrak akan berakhir'),
            self::ContractTerminated => __('Kontrak dihentikan'),
            self::ReceiptPosted => __('Penerimaan disahkan'),
            self::ReceiptReturned => __('Retur barang'),
            self::ReceiptCancelled => __('Penerimaan dibatalkan'),
            self::ReceiptMinutes => __('PDF BAST'),
            self::InvoiceSubmitted => __('Invoice masuk'),
            self::InvoiceReturned => __('Invoice dikembalikan'),
            self::InvoiceRejected => __('Invoice ditolak'),
            self::InvoiceApproved => __('Invoice disetujui'),
            self::InvoicePaid => __('Pembayaran invoice'),
            self::OrderClosed => __('PO ditutup'),
            self::ReportExportReady => __('Ekspor laporan siap'),
            self::ReportExportFailed => __('Ekspor laporan gagal'),
            self::ImportCompleted => __('Impor data selesai'),
            self::ImportFailed => __('Impor data terhenti'),
        };
    }

    /** @return array<string, string> Placeholder yang diizinkan dan penjelasannya. */
    public function placeholders(): array
    {
        $common = [
            ...($this->channel() === 'pdf' ? [] : ['nama' => __('Nama penerima')]),
            'nama_produk' => __('Nama produk'),
            'nama_perusahaan' => __('Nama perusahaan'),
        ];

        return $common + match ($this) {
            self::AccountCreated => ['email' => __('Email untuk masuk')],
            self::PasswordChanged, self::MfaReset => ['waktu' => __('Waktu kejadian')],
            self::BackupProblem => ['masalah' => __('Penyebab')],
            self::ApiTokenCreated => ['integrasi' => __('Nama token'), 'waktu' => __('Waktu kejadian')],
            self::VendorSubmitted => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor vendor')],
            self::VendorRevisionRequested => ['vendor' => __('Nama vendor'), 'catatan' => __('Catatan petugas')],
            self::VendorActivated => ['vendor' => __('Nama vendor')],
            self::VendorDeactivated => ['vendor' => __('Nama vendor'), 'alasan' => __('Alasan')],
            self::VendorDocumentSubmitted => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor vendor'), 'jenis' => __('Jenis dokumen')],
            self::VendorDocumentReviewed => ['vendor' => __('Nama vendor'), 'jenis' => __('Jenis dokumen'), 'hasil' => __('Hasil pemeriksaan'), 'catatan' => __('Catatan petugas')],
            self::VendorDocumentExpiring => ['vendor' => __('Nama vendor'), 'jenis' => __('Jenis dokumen'), 'tanggal' => __('Tanggal berakhir'), 'sisa_hari' => __('Sisa hari')],
            self::VendorBankSubmitted => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor vendor')],
            self::VendorBankChangeRequested => ['vendor' => __('Nama vendor'), 'rekening' => __('Bank dan empat angka terakhir rekening')],
            self::VendorBankReviewed => ['vendor' => __('Nama vendor'), 'rekening' => __('Bank dan empat angka terakhir rekening'), 'hasil' => __('Hasil pemeriksaan'), 'catatan' => __('Catatan petugas')],
            self::VendorBlacklisted, self::VendorBlacklistEnded => ['vendor' => __('Nama vendor')],
            self::ApprovalRequested, self::ApprovalOverdue => ['jenis' => __('Jenis dokumen'), 'dokumen' => __('Nomor dan judul dokumen'), 'nominal' => __('Nominal'), 'batas' => __('Batas waktu keputusan')],
            self::ApprovalDecided => ['jenis' => __('Jenis dokumen'), 'dokumen' => __('Nomor dan judul dokumen'), 'nominal' => __('Nominal'), 'hasil' => __('Hasil persetujuan'), 'catatan' => __('Catatan penyetuju')],
            self::ApprovalDelegated => ['pemberi' => __('Pemberi delegasi'), 'jenis' => __('Jenis dokumen'), 'mulai' => __('Tanggal mulai'), 'sampai' => __('Tanggal akhir')],
            self::RfqInvited => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::EvaluatorAssigned => ['paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::RfqExtended => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu'), 'alasan' => __('Alasan perpanjangan')],
            self::RfqClosed => ['paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu'), 'jumlah' => __('Jumlah penawaran masuk')],
            self::RfqEnded => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu'), 'hasil' => __('Status akhir')],
            self::RfqResult => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu'), 'hasil' => __('Hasil untuk vendor ini')],
            self::RfqQuestionAsked => ['paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::RfqQuestionAnswered => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::BidReceived => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu'), 'kode' => __('Kode tanda terima'), 'versi' => __('Versi penawaran'), 'waktu' => __('Waktu diterima')],
            self::ClarificationRequested => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::ClarificationAnswered => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::NegotiationInvited => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderInvited => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderPublished => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderAanwijzing => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderAddendum => ['vendor' => __('Nama vendor'), 'addendum' => __('Nomor addendum'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderOpeningRequested => ['tahap' => __('Sampul yang dibuka'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderAnnounced => ['vendor' => __('Nama vendor'), 'pemenang' => __('Nama pemenang'), 'hasil' => __('Hasil untuk vendor ini'), 'sanggah' => __('Akhir masa sanggah'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderObjectionSubmitted => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderObjectionAnswered => ['vendor' => __('Nama vendor'), 'hasil' => __('Hasil untuk vendor ini'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::TenderReevaluated => ['vendor' => __('Nama vendor'), 'paket' => __('Nomor paket'), 'judul' => __('Judul paket'), 'batas' => __('Batas waktu')],
            self::AanwijzingMinutes => ['nomor' => __('Nomor tender'), 'judul' => __('Judul tender')],
            self::OpeningMinutes => ['nomor' => __('Nomor tender'), 'judul' => __('Judul tender')],
            self::OrderSent => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor PO'), 'versi' => __('Versi PO'), 'total' => __('Total termasuk pajak'), 'kirim' => __('Jadwal kirim')],
            self::OrderRevising => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor PO'), 'alasan' => __('Alasan revisi')],
            self::OrderCancelled => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor PO'), 'alasan' => __('Alasan pembatalan')],
            self::OrderAcknowledged => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor PO'), 'catatan' => __('Catatan vendor')],
            self::OrderDocument => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor PO'), 'versi' => __('Versi PO')],
            self::ContractActivated => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor kontrak'), 'judul' => __('Judul kontrak'), 'berakhir' => __('Tanggal akhir kontrak')],
            self::ContractAmended => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor kontrak'), 'judul' => __('Judul kontrak'), 'berakhir' => __('Tanggal akhir kontrak'), 'addendum' => __('Nomor addendum'), 'nilai' => __('Nilai kontrak setelah addendum')],
            self::ContractExpiring => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor kontrak'), 'judul' => __('Judul kontrak'), 'berakhir' => __('Tanggal akhir kontrak'), 'sisa_hari' => __('Sisa hari')],
            self::ContractTerminated => ['vendor' => __('Nama vendor'), 'nomor' => __('Nomor kontrak'), 'judul' => __('Judul kontrak'), 'berakhir' => __('Tanggal akhir kontrak'), 'alasan' => __('Alasan penghentian')],
            self::ReceiptPosted => ['nomor' => __('Nomor penerimaan'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'tanggal' => __('Tanggal terima')],
            self::ReceiptReturned => ['nomor' => __('Nomor penerimaan'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'tanggal' => __('Tanggal terima'), 'rincian' => __('Barang, jumlah, dan alasan')],
            self::ReceiptCancelled => ['nomor' => __('Nomor penerimaan'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'tanggal' => __('Tanggal terima'), 'alasan' => __('Alasan pembatalan')],
            self::ReceiptMinutes => ['nomor' => __('Nomor penerimaan'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor')],
            self::InvoiceSubmitted => ['nomor' => __('Nomor invoice vendor'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'total' => __('Total invoice')],
            self::InvoiceReturned => ['nomor' => __('Nomor invoice vendor'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'total' => __('Total invoice'), 'alasan' => __('Yang perlu diperbaiki')],
            self::InvoiceRejected => ['nomor' => __('Nomor invoice vendor'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'total' => __('Total invoice'), 'alasan' => __('Alasan penolakan')],
            self::InvoiceApproved => ['nomor' => __('Nomor invoice vendor'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'total' => __('Total invoice'), 'dibayar' => __('Nominal setelah PPh'), 'tempo' => __('Tanggal jatuh tempo')],
            self::InvoicePaid => ['nomor' => __('Nomor invoice vendor'), 'po' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'total' => __('Total invoice'), 'dibayar' => __('Nominal pembayaran'), 'sisa' => __('Sisa tagihan'), 'referensi' => __('Nomor referensi')],
            self::OrderClosed => ['nomor' => __('Nomor PO'), 'vendor' => __('Nama vendor'), 'alasan' => __('Alasan penutupan')],
            self::ReportExportReady => ['laporan' => __('Nama laporan'), 'format' => __('Excel atau PDF'), 'baris' => __('Jumlah baris')],
            self::ReportExportFailed => ['laporan' => __('Nama laporan'), 'alasan' => __('Penyebab')],
            self::ImportCompleted => ['jenis' => __('Jenis data'), 'masuk' => __('Jumlah baris masuk'), 'gagal' => __('Jumlah baris gagal')],
            self::ImportFailed => ['jenis' => __('Jenis data'), 'masuk' => __('Jumlah baris masuk'), 'alasan' => __('Penyebab')],
        };
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::AccountCreated => 'Akun {{ nama_produk }} Anda',
            self::PasswordChanged => 'Kata sandi {{ nama_produk }} Anda diubah',
            self::MfaReset => '2FA akun {{ nama_produk }} Anda direset',
            self::ApiTokenCreated => 'Token API {{ integrasi }} dibuat',
            self::BackupProblem => 'Backup {{ nama_produk }} perlu diperiksa',
            self::VendorSubmitted => 'Pendaftaran vendor {{ vendor }} menunggu pemeriksaan',
            self::VendorRevisionRequested => 'Pendaftaran {{ vendor }} perlu diperbaiki',
            self::VendorActivated => '{{ vendor }} sudah menjadi vendor aktif',
            self::VendorDeactivated => 'Status vendor {{ vendor }} dinonaktifkan',
            self::VendorDocumentSubmitted => '{{ vendor }} memperbarui dokumen {{ jenis }}',
            self::VendorDocumentReviewed => 'Dokumen {{ jenis }}: {{ hasil }}',
            self::VendorDocumentExpiring => 'Dokumen {{ jenis }} berakhir {{ tanggal }}',
            self::VendorBankSubmitted => 'Rekening vendor {{ vendor }} menunggu verifikasi',
            self::VendorBankChangeRequested => 'Perubahan rekening {{ vendor }} diajukan',
            self::VendorBankReviewed => 'Rekening {{ rekening }}: {{ hasil }}',
            self::VendorBlacklisted => '{{ vendor }} tidak dapat mengikuti pengadaan',
            self::VendorBlacklistEnded => 'Pembatasan {{ vendor }} sudah berakhir',
            self::ApprovalRequested => 'Persetujuan diperlukan: {{ dokumen }}',
            self::ApprovalOverdue => 'Persetujuan lewat batas waktu: {{ dokumen }}',
            self::ApprovalDecided => '{{ dokumen }}: {{ hasil }}',
            self::ApprovalDelegated => '{{ pemberi }} mendelegasikan persetujuan kepada Anda',
            self::RfqInvited => 'Undangan penawaran {{ paket }}',
            self::EvaluatorAssigned => 'Anda ditugaskan menilai {{ paket }}',
            self::RfqExtended => 'Batas waktu {{ paket }} diperpanjang',
            self::RfqClosed => '{{ paket }} ditutup dengan {{ jumlah }} penawaran',
            self::RfqEnded => '{{ paket }}: {{ hasil }}',
            self::RfqResult => 'Hasil {{ paket }}: {{ hasil }}',
            self::RfqQuestionAsked => 'Pertanyaan baru untuk {{ paket }}',
            self::RfqQuestionAnswered => 'Jawaban baru untuk {{ paket }}',
            self::BidReceived => 'Penawaran {{ paket }} diterima',
            self::ClarificationRequested => 'Klarifikasi diperlukan untuk {{ paket }}',
            self::ClarificationAnswered => '{{ vendor }} menjawab klarifikasi {{ paket }}',
            self::NegotiationInvited => 'Negosiasi harga {{ paket }}',
            self::TenderInvited => 'Undangan tender {{ paket }}',
            self::TenderPublished => 'Tender terbuka {{ paket }}',
            self::TenderAanwijzing => 'Berita acara aanwijzing {{ paket }}',
            self::TenderAddendum => 'Addendum {{ addendum }} {{ paket }}',
            self::TenderOpeningRequested => 'Pembukaan {{ paket }} menunggu konfirmasi Anda',
            self::TenderAnnounced => 'Pengumuman pemenang {{ paket }}',
            self::TenderObjectionSubmitted => 'Sanggahan untuk {{ paket }}',
            self::TenderObjectionAnswered => 'Jawaban sanggahan {{ paket }}: {{ hasil }}',
            self::TenderReevaluated => 'Hasil {{ paket }} ditinjau ulang',
            self::AanwijzingMinutes => 'BERITA ACARA AANWIJZING',
            self::OpeningMinutes => 'BERITA ACARA PEMBUKAAN PENAWARAN',
            self::OrderSent => 'Purchase Order {{ nomor }}',
            self::OrderRevising => '{{ nomor }} sedang direvisi',
            self::OrderCancelled => '{{ nomor }} dibatalkan',
            self::OrderAcknowledged => '{{ nomor }} dikonfirmasi {{ vendor }}',
            self::OrderDocument => 'PURCHASE ORDER',
            self::ContractActivated => 'Kontrak {{ nomor }} berlaku',
            self::ContractAmended => 'Addendum {{ addendum }} kontrak {{ nomor }} berlaku',
            self::ContractExpiring => 'Kontrak {{ nomor }} berakhir {{ sisa_hari }} hari lagi',
            self::ContractTerminated => 'Kontrak {{ nomor }} dihentikan',
            self::ReceiptPosted => 'Penerimaan {{ nomor }} untuk PO {{ po }}',
            self::ReceiptReturned => 'Retur barang PO {{ po }}',
            self::ReceiptCancelled => 'Penerimaan {{ nomor }} dibatalkan',
            self::ReceiptMinutes => 'Berita Acara Serah Terima',
            self::InvoiceSubmitted => 'Invoice {{ nomor }} dari {{ vendor }}',
            self::InvoiceReturned => 'Invoice {{ nomor }} perlu diperbaiki',
            self::InvoiceRejected => 'Invoice {{ nomor }} ditolak',
            self::InvoiceApproved => 'Invoice {{ nomor }} disetujui',
            self::InvoicePaid => 'Pembayaran invoice {{ nomor }}',
            self::OrderClosed => 'PO {{ nomor }} ditutup',
            self::ReportExportReady => 'Ekspor {{ laporan }} siap diunduh',
            self::ReportExportFailed => 'Ekspor {{ laporan }} gagal',
            self::ImportCompleted => 'Impor {{ jenis }} selesai',
            self::ImportFailed => 'Impor {{ jenis }} terhenti',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::AccountCreated => "Halo {{ nama }},\n\nAkun Anda di {{ nama_produk }} {{ nama_perusahaan }} sudah dibuat. Masuk dengan email {{ email }}.\n\nBuat kata sandi lewat tombol di bawah. Tautan berlaku 60 menit. Bila sudah lewat, gunakan \"Lupa kata sandi\" di halaman masuk.",
            self::PasswordChanged => "Halo {{ nama }},\n\nKata sandi akun Anda diubah pada {{ waktu }}. Bila bukan Anda yang melakukannya, segera hubungi administrator.",
            self::MfaReset => "Halo {{ nama }},\n\nAdministrator mereset autentikasi dua langkah akun Anda pada {{ waktu }}. Aktifkan kembali saat Anda masuk. Bila Anda tidak memintanya, segera hubungi administrator.",
            self::BackupProblem => "Halo {{ nama }},\n\n{{ masalah }}\n\nTanpa backup yang sah, data tidak dapat dipulihkan bila server rusak. Minta pengelola server memeriksanya hari ini.",
            self::ApiTokenCreated => "Halo {{ nama }},\n\nToken API {{ integrasi }} dibuat untuk akun Anda pada {{ waktu }}. Bila bukan Anda yang membuatnya, cabut token itu di halaman Token API dan segera ganti kata sandi Anda.",
            self::VendorSubmitted => "Halo {{ nama }},\n\n{{ vendor }} ({{ nomor }}) mengajukan pendaftaran. Periksa dokumennya, lalu aktifkan atau minta perbaikan.",
            self::VendorRevisionRequested => "Halo {{ nama }},\n\nPendaftaran {{ vendor }} perlu diperbaiki.\n\nCatatan: {{ catatan }}\n\nPerbaiki datanya di portal vendor, lalu ajukan kembali.",
            self::VendorActivated => "Halo {{ nama }},\n\nPendaftaran {{ vendor }} sudah disetujui. Perusahaan Anda kini dapat diundang dalam pengadaan {{ nama_perusahaan }}.",
            self::VendorDeactivated => "Halo {{ nama }},\n\nStatus {{ vendor }} sebagai vendor {{ nama_perusahaan }} dinonaktifkan.\n\nAlasan: {{ alasan }}",
            self::VendorDocumentSubmitted => "Halo {{ nama }},\n\n{{ vendor }} ({{ nomor }}) mengunggah dokumen {{ jenis }} yang perlu diperiksa.",
            self::VendorDocumentReviewed => "Halo {{ nama }},\n\nDokumen {{ jenis }} milik {{ vendor }} sudah diperiksa. Hasil: {{ hasil }}.\n\nCatatan: {{ catatan }}",
            self::VendorDocumentExpiring => "Halo {{ nama }},\n\nDokumen {{ jenis }} milik {{ vendor }} berakhir pada {{ tanggal }} ({{ sisa_hari }} hari lagi). Unggah penggantinya di portal vendor. Vendor dengan dokumen wajib yang kedaluwarsa tidak dapat diundang atau menerima PO baru.",
            self::VendorBankSubmitted => "Halo {{ nama }},\n\nRekening bank {{ vendor }} ({{ nomor }}) perlu diverifikasi. Cocokkan dengan bukti rekening, dan hubungi vendor lewat kontak yang sudah dikenal bila ini perubahan.",
            self::VendorBankChangeRequested => "Halo {{ nama }},\n\nAda pengajuan rekening baru untuk {{ vendor }}: {{ rekening }}. Rekening lama tetap dipakai sampai rekening baru diverifikasi. Bila Anda tidak mengenali perubahan ini, segera hubungi {{ nama_perusahaan }}.",
            self::VendorBankReviewed => "Halo {{ nama }},\n\nRekening {{ rekening }} milik {{ vendor }} sudah diperiksa. Hasil: {{ hasil }}.\n\nCatatan: {{ catatan }}",
            self::VendorBlacklisted => "Halo {{ nama }},\n\n{{ vendor }} saat ini tidak dapat diundang atau menerima PO baru dari {{ nama_perusahaan }}. Hubungi tim pengadaan untuk informasi lebih lanjut.",
            self::VendorBlacklistEnded => "Halo {{ nama }},\n\nPembatasan terhadap {{ vendor }} sudah berakhir. Statusnya kini nonaktif. Perbarui dokumen yang diperlukan, lalu hubungi tim pengadaan {{ nama_perusahaan }} untuk pengaktifan kembali.",
            self::ApprovalRequested => "Halo {{ nama }},\n\n{{ jenis }} berikut menunggu keputusan Anda.\n\nDokumen: {{ dokumen }}\nNominal: {{ nominal }}\nBatas waktu: {{ batas }}",
            self::ApprovalOverdue => "Halo {{ nama }},\n\n{{ jenis }} berikut sudah lewat batas waktu dan masih menunggu keputusan Anda.\n\nDokumen: {{ dokumen }}\nNominal: {{ nominal }}\nBatas waktu: {{ batas }}",
            self::ApprovalDecided => "Halo {{ nama }},\n\nHasil persetujuan {{ jenis }}: {{ hasil }}.\n\nDokumen: {{ dokumen }}\nNominal: {{ nominal }}\nCatatan: {{ catatan }}",
            self::ApprovalDelegated => "Halo {{ nama }},\n\n{{ pemberi }} mendelegasikan wewenang persetujuannya kepada Anda mulai {{ mulai }} sampai {{ sampai }}.\n\nJenis dokumen: {{ jenis }}\n\nKeputusan Anda dicatat atas nama pemberi delegasi.",
            self::RfqInvited => "Halo {{ nama }},\n\n{{ vendor }} diundang mengirim penawaran untuk {{ judul }} ({{ paket }}).\n\nBatas waktu: {{ batas }}\n\nSetiap akun vendor dapat melihat rincian, mengajukan pertanyaan, dan mengirim penawaran di portal. Penawaran tersegel sampai batas waktu.",
            self::EvaluatorAssigned => "Halo {{ nama }},\n\nAnda menjadi evaluator untuk {{ judul }} ({{ paket }}). Nyatakan ada atau tidaknya konflik kepentingan sebelum menilai.\n\nPenilaian dimulai setelah penawaran dibuka, paling cepat {{ batas }}.",
            self::RfqExtended => "Halo {{ nama }},\n\nBatas waktu penawaran {{ judul }} ({{ paket }}) menjadi {{ batas }}.\n\nAlasan: {{ alasan }}\n\nPenawaran yang sudah dikirim tetap berlaku dan masih dapat diganti sebelum batas waktu baru.",
            self::RfqClosed => "Halo {{ nama }},\n\nBatas waktu {{ judul }} ({{ paket }}) sudah lewat. Penawaran yang masuk: {{ jumlah }}.\n\nBuka penawaran untuk memulai evaluasi, atau nyatakan paket ini gagal bila penawarannya tidak cukup.",
            self::RfqEnded => "Halo {{ nama }},\n\nPengadaan {{ judul }} ({{ paket }}) dihentikan dengan status {{ hasil }}. Tidak ada tindak lanjut yang diperlukan dari {{ vendor }}. Bila pengadaan diulang, undangan baru akan dikirim.",
            self::RfqResult => "Halo {{ nama }},\n\nHasil penawaran {{ vendor }} untuk {{ judul }} ({{ paket }}): {{ hasil }}.\n\nTerima kasih atas partisipasi Anda.",
            self::RfqQuestionAsked => "Halo {{ nama }},\n\nAda pertanyaan peserta untuk {{ judul }} ({{ paket }}). Jawaban Anda akan terlihat oleh semua peserta tanpa nama penanya.",
            self::RfqQuestionAnswered => "Halo {{ nama }},\n\nAda jawaban pertanyaan peserta untuk {{ judul }} ({{ paket }}). Baca sebelum mengirim penawaran, karena jawabannya berlaku bagi semua peserta.",
            self::BidReceived => "Halo {{ nama }},\n\nPenawaran {{ vendor }} untuk {{ judul }} ({{ paket }}) sudah diterima.\n\nKode tanda terima: {{ kode }}\nVersi: {{ versi }}\nWaktu: {{ waktu }}\n\nIsinya tersegel sampai pembukaan. Anda masih dapat mengganti atau menariknya sebelum {{ batas }}.",
            self::ClarificationRequested => "Halo {{ nama }},\n\nTim pengadaan meminta klarifikasi atas penawaran {{ vendor }} untuk {{ judul }} ({{ paket }}). Jawab lewat portal vendor. Klarifikasi tidak mengubah harga.",
            self::ClarificationAnswered => "Halo {{ nama }},\n\n{{ vendor }} sudah menjawab klarifikasi untuk {{ judul }} ({{ paket }}).",
            self::NegotiationInvited => "Halo {{ nama }},\n\n{{ vendor }} diundang mengirim harga akhir untuk {{ judul }} ({{ paket }}).\n\nBatas waktu: {{ batas }}\n\nHarga baru tidak boleh lebih tinggi dari penawaran sebelumnya. Bila tidak dikirim, penawaran terakhir tetap berlaku.",
            self::TenderInvited => "Halo {{ nama }},\n\n{{ vendor }} diundang mengikuti tender {{ judul }} ({{ paket }}).\n\nBatas penawaran: {{ batas }}\n\nDaftar lebih dulu di portal vendor sebelum batas pendaftaran, lalu baca jadwal dan dokumennya.",
            self::TenderPublished => "Halo {{ nama }},\n\nTender {{ judul }} ({{ paket }}) dibuka untuk vendor di bidang usaha {{ vendor }}.\n\nBatas penawaran: {{ batas }}\n\nUntuk mengikutinya, daftar di portal vendor sebelum batas pendaftaran.",
            self::TenderAanwijzing => "Halo {{ nama }},\n\nBerita acara aanwijzing {{ judul }} ({{ paket }}) sudah tersedia di portal vendor. Isinya berlaku bagi semua peserta, termasuk yang tidak hadir.",
            self::TenderAddendum => "Halo {{ nama }},\n\nAddendum nomor {{ addendum }} untuk {{ judul }} ({{ paket }}) sudah diterbitkan. Baca di portal vendor dan sesuaikan penawaran {{ vendor }} bila perlu.\n\nBatas penawaran: {{ batas }}",
            self::TenderOpeningRequested => "Halo {{ nama }},\n\n{{ tahap }} tender {{ judul }} ({{ paket }}) siap dibuka. Pembukaan memerlukan konfirmasi dua anggota panitia yang berbeda.",
            self::TenderAnnounced => "Halo {{ nama }},\n\nPemenang tender {{ judul }} ({{ paket }}): {{ pemenang }}.\n\nHasil untuk {{ vendor }}: {{ hasil }}\nMasa sanggah: {{ sanggah }}\n\nNilai Anda dapat dilihat di portal vendor.",
            self::TenderObjectionSubmitted => "Halo {{ nama }},\n\n{{ vendor }} mengajukan sanggahan atas hasil {{ judul }} ({{ paket }}). Tender tidak dapat diselesaikan sebelum sanggahan ini dijawab.",
            self::TenderObjectionAnswered => "Halo {{ nama }},\n\nSanggahan {{ vendor }} atas {{ judul }} ({{ paket }}) sudah dijawab dengan hasil: {{ hasil }}. Baca penjelasannya di portal vendor.",
            self::TenderReevaluated => "Halo {{ nama }},\n\nPengumuman pemenang {{ judul }} ({{ paket }}) dicabut karena ada sanggahan yang diterima. Panitia meninjau ulang hasilnya, dan pengumuman baru akan dikirim ke {{ vendor }}.",
            self::AanwijzingMinutes => 'Berita acara ini menjadi bagian dari dokumen tender {{ nomor }} dan berlaku bagi semua peserta.',
            self::OpeningMinutes => 'Berita acara ini dibuat otomatis setelah dua anggota panitia mengonfirmasi pembukaan tender {{ nomor }}.',
            self::OrderSent => "Halo {{ nama }},\n\n{{ nama_perusahaan }} mengirim Purchase Order {{ nomor }} versi {{ versi }} kepada {{ vendor }}.\n\nTotal: {{ total }}\nJadwal kirim: {{ kirim }}\n\nDokumennya terlampir. Konfirmasi penerimaan PO lewat portal vendor.",
            self::OrderRevising => "Halo {{ nama }},\n\nPurchase Order {{ nomor }} untuk {{ vendor }} sedang direvisi.\n\nAlasan: {{ alasan }}\n\nTunggu versi baru sebelum melanjutkan pengiriman. Kami akan mengirimkannya setelah disetujui.",
            self::OrderCancelled => "Halo {{ nama }},\n\nPurchase Order {{ nomor }} untuk {{ vendor }} dibatalkan. Jangan melanjutkan pengiriman.\n\nAlasan: {{ alasan }}",
            self::OrderAcknowledged => "Halo {{ nama }},\n\n{{ vendor }} sudah mengonfirmasi Purchase Order {{ nomor }}.\n\nCatatan: {{ catatan }}",
            self::OrderDocument => "Cantumkan nomor {{ nomor }} pada surat jalan dan invoice.\nBarang atau jasa yang tidak sesuai dapat ditolak saat diterima.\nPerubahan pesanan hanya sah melalui versi PO baru dari {{ nama_perusahaan }}.",
            self::ContractActivated => "Halo {{ nama }},\n\nKontrak {{ nomor }} ({{ judul }}) antara {{ nama_perusahaan }} dan {{ vendor }} sudah berlaku sampai {{ berakhir }}.\n\nDokumen, termin, dan kewajibannya dapat dibaca di portal vendor.",
            self::ContractAmended => "Halo {{ nama }},\n\nAddendum {{ addendum }} untuk kontrak {{ nomor }} ({{ judul }}) sudah berlaku.\n\nNilai kontrak: {{ nilai }}\nBerakhir: {{ berakhir }}",
            self::ContractExpiring => "Halo {{ nama }},\n\nKontrak {{ nomor }} ({{ judul }}) dengan {{ vendor }} berakhir pada {{ berakhir }}, {{ sisa_hari }} hari lagi.\n\nAjukan addendum bila perlu diperpanjang.",
            self::ContractTerminated => "Halo {{ nama }},\n\nKontrak {{ nomor }} ({{ judul }}) dengan {{ vendor }} dihentikan.\n\nAlasan: {{ alasan }}\n\nPO yang sudah berjalan diselesaikan sesuai pemberitahuan masing-masing PO.",
            self::ReceiptPosted => "Kiriman Anda untuk PO {{ po }} tanggal {{ tanggal }} sudah diperiksa dan diterima.\n\nBuka portal untuk melihat hasil pemeriksaan, mengunduh BAST, dan mengajukan invoice.",
            self::ReceiptReturned => "Sebagian barang dari penerimaan {{ nomor }} dikembalikan.\n\n{{ rincian }}\n\nJumlah yang dapat ditagih ikut berkurang.",
            self::ReceiptCancelled => "Penerimaan {{ nomor }} untuk PO {{ po }} dibatalkan.\n\nAlasan: {{ alasan }}",
            self::ReceiptMinutes => 'Demikian berita acara ini dibuat sebagai bukti serah terima atas {{ po }} dari {{ vendor }}.',
            self::InvoiceSubmitted => "{{ vendor }} mengajukan invoice {{ nomor }} untuk PO {{ po }} senilai {{ total }}.\n\nPeriksa kelengkapannya, lalu mulai verifikasi.",
            self::InvoiceReturned => "Invoice {{ nomor }} untuk PO {{ po }} dikembalikan.\n\nYang perlu diperbaiki: {{ alasan }}\n\nPerbaiki lalu ajukan lagi lewat portal.",
            self::InvoiceRejected => "Invoice {{ nomor }} untuk PO {{ po }} ditolak.\n\nAlasan: {{ alasan }}",
            self::InvoiceApproved => "Invoice {{ nomor }} untuk PO {{ po }} disetujui.\n\nYang akan dibayar: {{ dibayar }}\nJatuh tempo: {{ tempo }}",
            self::InvoicePaid => "Pembayaran untuk invoice {{ nomor }} sudah dilakukan.\n\nNominal: {{ dibayar }}\nReferensi: {{ referensi }}\nSisa tagihan: {{ sisa }}",
            self::OrderClosed => "PO {{ nomor }} ditutup, sehingga tidak menerima pengiriman lagi. Invoice yang sudah disetujui tetap dibayar.\n\nAlasan: {{ alasan }}",
            self::ReportExportReady => "Berkas {{ format }} untuk laporan {{ laporan }} sudah selesai dengan {{ baris }} baris.\n\nBuka halaman Ekspor saya untuk mengunduhnya. Berkas dihapus otomatis setelah masa simpan habis.",
            self::ReportExportFailed => "Laporan {{ laporan }} tidak dapat diekspor.\n\nPenyebab: {{ alasan }}",
            self::ImportCompleted => "Impor {{ jenis }} sudah selesai. {{ masuk }} baris masuk dan {{ gagal }} baris gagal.\n\nBuka halaman impor untuk melihat alasannya dan mengunduh baris yang gagal.",
            self::ImportFailed => "Impor {{ jenis }} terhenti setelah {{ masuk }} baris masuk.\n\nPenyebab: {{ alasan }}",
        };
    }

    /** Template PDF mengatur judul dan teks penutup dokumen. Isi tabelnya selalu berasal dari data. */
    public function channel(): string
    {
        return in_array($this, [self::OrderDocument, self::AanwijzingMinutes, self::OpeningMinutes, self::ReceiptMinutes], true) ? 'pdf' : 'email';
    }

    /** Pesan yang memuat tautan rahasia hanya dikirim lewat email. */
    public function storesInDatabase(): bool
    {
        return $this !== self::AccountCreated;
    }
}
