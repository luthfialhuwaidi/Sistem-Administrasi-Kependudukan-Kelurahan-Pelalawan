<?php

namespace App\Filament\Resources\Pengajuans\Schemas;

use App\Enums\StatusPengajuan;
use App\Models\Pengajuan;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PengajuanInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([

            Section::make('Ringkasan')
                ->columns(3)
                ->schema([
                    TextEntry::make('nomor_pengajuan')->label('Nomor pengajuan')->copyable(),
                    TextEntry::make('status')
                        ->label('Status')
                        ->badge()
                        ->formatStateUsing(fn ($state) => StatusPengajuan::dari($state)?->label())
                        ->color(fn ($state) => StatusPengajuan::dari($state)?->warna() ?? 'gray'),
                    TextEntry::make('jenisSurat.nama')->label('Layanan'),
                    TextEntry::make('diajukan_at')->label('Diajukan')->dateTime('d M Y, H:i'),
                    TextEntry::make('petugas.name')->label('Ditangani oleh')->placeholder('Belum ada'),
                    TextEntry::make('selesai_at')->label('Proses berakhir')->dateTime('d M Y, H:i')->placeholder('-'),
                ]),

            Section::make('Data Pemohon')
                ->columns(2)
                ->schema([
                    TextEntry::make('nama_lengkap')->label('Nama lengkap'),
                    TextEntry::make('no_hp')->label('Nomor HP'),
                    TextEntry::make('nik')
                        ->label('NIK (disamarkan)')
                        ->formatStateUsing(fn ($state) => self::samarkan($state)),
                    TextEntry::make('no_kk')
                        ->label('Nomor KK (disamarkan)')
                        ->formatStateUsing(fn ($state) => self::samarkan($state)),
                    TextEntry::make('alamat_ktp')->label('Alamat sesuai KTP')->columnSpanFull(),
                    TextEntry::make('alamat_domisili')
                        ->label('Alamat domisili')
                        ->placeholder('Sama dengan alamat KTP')
                        ->columnSpanFull(),
                    TextEntry::make('tujuan')->label('Tujuan pengajuan'),
                    TextEntry::make('keterangan')->label('Keterangan')->placeholder('-'),
                    KeyValueEntry::make('data_tambahan')
                        ->label('Isian tambahan')
                        ->state(fn (Pengajuan $record): array => self::isianTambahan($record))
                        ->visible(fn (Pengajuan $record): bool => filled($record->data_tambahan))
                        ->columnSpanFull(),
                ]),

            
            Section::make('Dokumen Persyaratan')
                ->description(
                    'Hasil CNN hanya rekomendasi awal untuk kualitas gambar, bukan verifikasi keaslian atau kebenaran dokumen. Petugas tetap memeriksa isi dokumen.'
                )
                ->schema([
                    RepeatableEntry::make('dokumenAktif')
                        ->hiddenLabel()
                        ->columns(3)
                        ->schema([
                            TextEntry::make('persyaratan.nama')
                                ->label('Persyaratan'),

                            TextEntry::make('nama_asli')
                                ->label('Berkas (klik untuk membuka)')
                                ->color('primary')
                                ->url(fn ($record) => route('petugas.dokumen.unduh', $record))
                                ->openUrlInNewTab(),

                            TextEntry::make('versi')
                                ->label('Versi dokumen')
                                ->prefix('v'),

                            TextEntry::make('hasilTerbaru.status_proses')
                                ->label('Status analisis')
                                ->badge()
                                ->formatStateUsing(fn ($state) => match ($state) {
                                    'ok' => 'Berhasil',
                                    'gagal' => 'Gagal',
                                    default => 'Belum diperiksa',
                                })
                                ->color(fn ($state) => match ($state) {
                                    'ok' => 'success',
                                    'gagal' => 'danger',
                                    default => 'gray',
                                }),

                            TextEntry::make('hasilTerbaru.label')
                                ->label('Hasil CNN')
                                ->badge()
                                ->placeholder('Belum diperiksa')
                                ->formatStateUsing(fn ($state) => self::labelCnn($state))
                                ->color(fn ($state) => match ($state) {
                                    'good' => 'success',
                                    'blurry', 'cropped', 'low_light', 'glare' => 'warning',
                                    default => 'gray',
                                }),

                            TextEntry::make('hasilTerbaru.confidence')
                                ->label('Keyakinan model')
                                ->placeholder('-')
                                ->formatStateUsing(fn ($state) => $state === null
                                    ? '-'
                                    : number_format((float) $state * 100, 1) . '%'),

                            TextEntry::make('hasilTerbaru.model_version')
                                ->label('Versi model CNN')
                                ->placeholder('-'),

                            TextEntry::make('hasilTerbaru.inference_ms')
                                ->label('Waktu analisis')
                                ->formatStateUsing(fn ($state) => $state === null
                                    ? '-'
                                    : $state . ' ms'),

                            TextEntry::make('hasilTerbaru.rekomendasi')
                                ->label('Rekomendasi CNN')
                                ->placeholder('Belum ada rekomendasi')
                                ->columnSpanFull(),
                        ]),
                ]),

            Section::make('Catatan Perbaikan')
                ->visible(fn (Pengajuan $record): bool => $record->catatanPerbaikan->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('catatanPerbaikan')
                        ->hiddenLabel()
                        ->columns(4)
                        ->schema([
                            TextEntry::make('isi')->label('Catatan')->columnSpan(2),
                            TextEntry::make('petugas.name')->label('Petugas'),
                            TextEntry::make('sudah_dipenuhi')
                                ->label('Status')
                                ->badge()
                                ->formatStateUsing(fn ($state) => $state ? 'Sudah dipenuhi' : 'Belum dipenuhi')
                                ->color(fn ($state) => $state ? 'success' : 'warning'),
                        ]),
                ]),

            Section::make('Riwayat Status')
                ->schema([
                    RepeatableEntry::make('histori')
                        ->hiddenLabel()
                        ->columns(4)
                        ->schema([
                            TextEntry::make('created_at')->label('Waktu')->dateTime('d M Y, H:i'),
                            TextEntry::make('ke_status')
                                ->label('Status')
                                ->badge()
                                ->formatStateUsing(fn ($state) => StatusPengajuan::dari($state)?->label())
                                ->color(fn ($state) => StatusPengajuan::dari($state)?->warna() ?? 'gray'),
                            TextEntry::make('user.name')->label('Oleh')->placeholder('Sistem / pemohon'),
                            TextEntry::make('catatan')->label('Catatan')->placeholder('-'),
                        ]),
                ]),
        ]);
    }

    /** 1471************0001 -> 4 digit awal dan 4 digit akhir saja. */
    private static function samarkan(mixed $nilai): string
    {
        $nilai = is_string($nilai) ? $nilai : '';

        if (strlen($nilai) < 9) {
            return '********';
        }

        return substr($nilai, 0, 4) . str_repeat('*', strlen($nilai) - 8) . substr($nilai, -4);
    }

    /** @return array<string, string> [label => nilai], memakai label dari definisi field_tambahan */
    private static function isianTambahan(Pengajuan $pengajuan): array
    {
        $data = (array) $pengajuan->data_tambahan;
        $hasil = [];

        foreach ((array) ($pengajuan->jenisSurat?->field_tambahan ?? []) as $field) {
            $nilai = $data[$field['key']] ?? null;

            if (filled($nilai)) {
                $hasil[(string) ($field['label'] ?? $field['key'])] = (string) $nilai;
            }
        }

        return $hasil;
    }

    private static function labelCnn(mixed $label): string
    {
        return match ($label) {
            'good' => 'Layak diperiksa',
            'blurry' => 'Terlalu blur',
            'cropped' => 'Terpotong',
            'low_light' => 'Terlalu gelap',
            'glare' => 'Terlalu silau',
            default => 'Belum diperiksa',
        };
    }
}