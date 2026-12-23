<?php

namespace App\Filament\Resources\Pengajuans\Pages;

use App\Enums\StatusPengajuan;
use App\Exceptions\StatusException;
use App\Filament\Resources\Pengajuans\PengajuanResource;
use App\Models\AuditLog;
use App\Services\PesanPemohon;
use App\Services\StatusService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewPengajuan extends ViewRecord
{
    protected static string $resource = PengajuanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->aksiStatus('mulai_periksa', 'Mulai Periksa', StatusPengajuan::DalamPemeriksaan, 'info', Heroicon::OutlinedMagnifyingGlass),
            $this->aksiStatus('minta_perbaikan', 'Minta Perbaikan', StatusPengajuan::PerluPerbaikan, 'warning', Heroicon::OutlinedExclamationTriangle),
            $this->aksiStatus('setujui', 'Setujui', StatusPengajuan::Disetujui, 'success', Heroicon::OutlinedCheckCircle),
            $this->aksiStatus('tolak', 'Tolak', StatusPengajuan::Ditolak, 'danger', Heroicon::OutlinedXCircle),
            $this->aksiStatus('selesai', 'Tandai Selesai', StatusPengajuan::Selesai, 'success', Heroicon::OutlinedFlag),
            $this->aksiKirimWa(),
            $this->aksiTampilkanIdentitas(),
        ];
    }

    /** Aksi perubahan status. Tampil hanya jika transisinya sah menurut Enum. */
    private function aksiStatus(string $nama, string $label, StatusPengajuan $tujuan, string $warna, Heroicon $ikon): Action
    {
        $wajib = $tujuan->memerlukanCatatan();

        return Action::make($nama)
            ->label($label)
            ->icon($ikon)
            ->color($warna)
            ->visible(fn (): bool => $this->record->status->bolehKe($tujuan))
            ->modalHeading($label)
            ->modalDescription("Status pengajuan akan diubah menjadi '{$tujuan->label()}'.")
            ->modalSubmitActionLabel('Ya, lanjutkan')
            ->schema([
                Textarea::make('catatan')
                    ->label($wajib ? 'Catatan / alasan (wajib, dapat dilihat pemohon)' : 'Catatan (opsional)')
                    ->required($wajib)
                    ->maxLength(1000)
                    ->rows(3),
            ])
            ->action(function (array $data) use ($tujuan): void {
                try {
                    app(StatusService::class)->ubah(
                        $this->record,
                        $tujuan,
                        auth()->user(),
                        $data['catatan'] ?? null,
                        request()->ip(),
                    );
                } catch (StatusException $e) {
                    $this->record->refresh();

                    Notification::make()
                        ->title('Status tidak dapat diubah')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                $this->record->refresh();

                $ajakan = app(PesanPemohon::class)->tautanWa($this->record) !== null
                    ? 'Beri tahu pemohon lewat tombol "Kirim WhatsApp ke Pemohon".'
                    : null;

                Notification::make()
                    ->title("Status diubah menjadi '{$tujuan->label()}'")
                    ->body($ajakan)
                    ->success()
                    ->send();
            });
    }

    /** Membuka WhatsApp dengan pesan siap kirim ke pemohon. Lewat route khusus agar tercatat di audit. */
    private function aksiKirimWa(): Action
    {
        return Action::make('kirim_wa')
            ->label('Kirim WhatsApp ke Pemohon')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('success')
            ->visible(fn (): bool => app(PesanPemohon::class)->tautanWa($this->record) !== null)
            ->url(fn (): string => route('petugas.pengajuan.wa', $this->record))
            ->openUrlInNewTab();
    }

    /** Membuka NIK dan No. KK utuh. Setiap pembukaan tercatat di audit log. */
    private function aksiTampilkanIdentitas(): Action
    {
        return Action::make('tampilkan_identitas')
            ->label('Tampilkan NIK & No. KK')
            ->icon(Heroicon::OutlinedIdentification)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Tampilkan data identitas?')
            ->modalDescription('NIK dan No. KK adalah data sensitif. Setiap akses dicatat di audit log.')
            ->modalSubmitActionLabel('Tampilkan')
            ->action(function (): void {
                $p = $this->record;

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'aksi' => 'pengajuan.identitas_dilihat',
                    'pengajuan_id' => $p->id,
                    'nomor_pengajuan' => $p->nomor_pengajuan,
                    'ip_address' => request()->ip(),
                ]);

                Notification::make()
                    ->title('Data identitas')
                    ->body("NIK: {$p->nik} | No. KK: {$p->no_kk}")
                    ->persistent()
                    ->send();
            });
    }
}