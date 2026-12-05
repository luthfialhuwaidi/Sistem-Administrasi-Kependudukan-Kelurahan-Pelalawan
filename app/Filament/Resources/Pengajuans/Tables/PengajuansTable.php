<?php

namespace App\Filament\Resources\Pengajuans\Tables;

use App\Enums\StatusPengajuan;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PengajuansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nomor_pengajuan')
                    ->label('Nomor')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('nama_lengkap')
                    ->label('Pemohon')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('jenisSurat.nama')
                    ->label('Layanan')
                    ->wrap(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => StatusPengajuan::dari($state)?->label())
                    ->color(fn ($state) => StatusPengajuan::dari($state)?->warna() ?? 'gray'),
                TextColumn::make('diajukan_at')
                    ->label('Diajukan')
                    ->dateTime('d M Y, H:i')
                    ->sortable(),
            ])
            ->defaultSort('diajukan_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(StatusPengajuan::opsi()),
                SelectFilter::make('jenis_surat_id')
                    ->label('Layanan')
                    ->relationship('jenisSurat', 'nama'),
            ])
            ->recordActions([
                ViewAction::make()->label('Lihat'),
            ])
            ->emptyStateHeading('Belum ada pengajuan')
            ->emptyStateDescription('Pengajuan dari website akan muncul di sini.');
    }
}