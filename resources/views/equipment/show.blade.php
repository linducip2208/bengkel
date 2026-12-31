@extends('layouts.app')
@section('title', $equipment->name)
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="fas fa-toolbox me-2"></i>{{ $equipment->name }}</h4>
    <a href="{{ route('equipment.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Kembali</a>
</div>
<div class="row">
    <div class="col-md-6">
        <div class="card mb-3"><div class="card-body">
            <div class="table-responsive">
            <table class="table table-sm mb-0">
                <tr><td class="text-muted">Kode</td><td>{{ $equipment->code ?? '-' }}</td></tr>
                <tr><td class="text-muted">Kategori</td><td>{{ $equipment->category }}</td></tr>
                @php $statusClass = ['available'=>'success','active'=>'success','in_use'=>'info','maintenance'=>'warning','broken'=>'danger']; $statusLabel = ['available'=>'Tersedia','active'=>'Tersedia','in_use'=>'Dipakai','maintenance'=>'Maintenance','broken'=>'Rusak']; @endphp
                <tr><td class="text-muted">Status</td><td><span class="badge bg-{{ $statusClass[$equipment->status] ?? 'secondary' }}">{{ $statusLabel[$equipment->status] ?? ucfirst($equipment->status) }}</span></td></tr>
                <tr><td class="text-muted">Harga Beli</td><td>@money($equipment->purchase_price)</td></tr>
                <tr><td class="text-muted">Tanggal Beli</td><td>{{ $equipment->purchase_date?->format('d M Y') ?? '-' }}</td></tr>
                <tr><td class="text-muted">Next Maintenance</td><td class="{{ $equipment->is_due_maintenance ? 'text-danger fw-bold' : '' }}">{{ $equipment->next_maintenance_date?->format('d M Y') ?? '-' }}</td></tr>
            </table>
            </div>
        </div></div>
    </div>
    <div class="col-md-6">
        <div class="card"><div class="card-header"><strong>Maintenance Log</strong></div><div class="card-body">
            @forelse($equipment->maintenanceLogs as $log)
            <div class="border-bottom pb-2 mb-2">
                <small class="text-muted">{{ $log->maintenance_date->format('d/m/Y') }}@if($log->performed_by) · {{ $log->performed_by }}@endif</small>
                <br>{{ $log->description }}
                @if($log->cost)<br><small class="text-muted">Biaya: @money($log->cost)</small>@endif
            </div>
            @empty
            <p class="text-muted">Belum ada catatan maintenance.</p>
            @endforelse
            @can('equipment.edit')
            <hr>
            <h6>Tambah Catatan Maintenance</h6>
            <form method="POST" action="{{ route('equipment.maintenance-logs.store', $equipment) }}">
                @csrf
                <div class="mb-2">
                    <label class="form-label" for="maintenanceDate">Tanggal</label>
                    <input type="date" name="maintenance_date" id="maintenanceDate" class="form-control @error('maintenance_date') is-invalid @enderror" value="{{ old('maintenance_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                    @error('maintenance_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-2">
                    <label class="form-label" for="performedBy">Dikerjakan oleh</label>
                    <input type="text" name="performed_by" id="performedBy" class="form-control @error('performed_by') is-invalid @enderror" value="{{ old('performed_by', auth()->user()->name) }}" maxlength="100">
                    @error('performed_by')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-2">
                    <label class="form-label" for="maintenanceCost">Biaya (Rp)</label>
                    <input type="number" name="cost" id="maintenanceCost" class="form-control @error('cost') is-invalid @enderror" value="{{ old('cost') }}" min="0" step="0.01">
                    @error('cost')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-2">
                    <label class="form-label" for="maintenanceDescription">Catatan</label>
                    <textarea name="description" id="maintenanceDescription" class="form-control @error('description') is-invalid @enderror" rows="3" maxlength="10000" required>{{ old('description') }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn btn-primary">Simpan Catatan Maintenance</button>
            </form>
            @endcan
        </div></div>
    </div>
</div>
@endsection
