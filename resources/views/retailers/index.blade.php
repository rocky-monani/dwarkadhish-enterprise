@extends('layouts.app')

@section('title', 'Retailer Master')

@section('content')
@php $isAdmin = auth()->user()?->isAdmin(); @endphp

<div style="max-width: 1050px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px;">

    <!-- Header & Add Retailer -->
    <div class="card" style="margin-bottom: 0;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <h3 class="card-title">Retailer Master</h3>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
                    Manage official Amaron retailer names used in Inward &amp; CRM Auto-Creation.
                </div>
            </div>
            @if($isAdmin)
                <div style="display: flex; gap: 8px;">
                    <a href="{{ route('retailers.index') }}" class="btn {{ !$showDeleted ? 'btn-primary' : 'btn-outline' }}" style="height: 32px; padding: 0 12px; font-size: 12px;">
                        Active Retailers
                    </a>
                    <a href="{{ route('retailers.index', ['deleted' => 1]) }}" class="btn {{ $showDeleted ? 'btn-primary' : 'btn-outline' }}" style="height: 32px; padding: 0 12px; font-size: 12px;">
                        Deleted (Trash)
                    </a>
                </div>
            @endif
        </div>

        @if(!$showDeleted)
        <form action="{{ route('retailers.master_store') }}" method="POST" style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px;">
            @csrf
            <input type="text" name="name" class="form-control" style="flex: 1; min-width: 260px;" placeholder="Enter new official retailer name (e.g. DIAMOND ENTERPRISE - JAMNAGAR)" required>
            <button type="submit" class="btn btn-primary">+ Add Retailer</button>
        </form>
        @endif

        <form action="{{ route('retailers.index') }}" method="GET" style="display: flex; gap: 10px; flex-wrap: wrap;">
            @if($showDeleted)
                <input type="hidden" name="deleted" value="1">
            @endif
            <input type="text" name="search" value="{{ $search }}" class="form-control" style="flex: 1; min-width: 240px;" placeholder="Search retailer name...">
            <button type="submit" class="btn btn-outline">Search</button>
            @if($search !== '')
                <a href="{{ route('retailers.index', $showDeleted ? ['deleted' => 1] : []) }}" class="btn btn-outline">Clear</a>
            @endif
        </form>
    </div>

    <!-- Retailers Table -->
    <div class="card" style="margin-bottom: 0; padding: 0; overflow: hidden;">
        <div class="table-responsive">
            <table class="data-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="width: 70px; text-align: left; padding: 12px 16px;">#</th>
                        <th style="text-align: left; padding: 12px 16px;">Retailer Name</th>
                        <th style="width: 160px; text-align: left; padding: 12px 16px;">{{ $showDeleted ? 'Deleted At' : 'Updated' }}</th>
                        <th style="width: 220px; text-align: right; padding: 12px 16px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($retailers as $index => $retailer)
                    <tr style="border-top: 1px solid var(--border-color);">
                        <td style="padding: 10px 16px; color: var(--text-muted);" class="tabular">
                            {{ $retailers->firstItem() + $index }}
                        </td>
                        <td style="padding: 10px 16px; font-weight: 500;">
                            <span id="ret_label_{{ $retailer->id }}">{{ $retailer->name }}</span>
                            @if(!$showDeleted)
                            <form id="ret_edit_form_{{ $retailer->id }}" action="{{ route('retailers.update', $retailer->id) }}" method="POST" style="display: none; gap: 8px; align-items: center;">
                                @csrf
                                @method('PUT')
                                <input type="text" name="name" value="{{ $retailer->name }}" class="form-control" style="height: 32px; font-size: 13px; flex: 1;" required>
                                <button type="submit" class="btn btn-primary" style="height: 32px; padding: 0 10px; font-size: 12px;">Save</button>
                                <button type="button" onclick="toggleRetailerEdit({{ $retailer->id }}, false)" class="btn btn-outline" style="height: 32px; padding: 0 10px; font-size: 12px;">Cancel</button>
                            </form>
                            @endif
                        </td>
                        <td style="padding: 10px 16px; font-size: 12px; color: var(--text-muted);" class="tabular">
                            {{ $showDeleted ? $retailer->deleted_at?->format('d-m-Y H:i') : $retailer->updated_at?->format('d-m-Y') }}
                        </td>
                        <td style="padding: 10px 16px; text-align: right;">
                            <div style="display: inline-flex; gap: 6px;">
                                @if(!$showDeleted)
                                    <button type="button" onclick="toggleRetailerEdit({{ $retailer->id }}, true)" class="btn btn-outline" style="height: 30px; padding: 0 10px; font-size: 12px;">
                                        Edit
                                    </button>
                                    @if($isAdmin)
                                    <form action="{{ route('retailers.destroy', $retailer->id) }}" method="POST" onsubmit="return confirm('Soft-delete retailer {{ addslashes($retailer->name) }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline" style="height: 30px; padding: 0 10px; font-size: 12px; color: var(--accent-red); border-color: rgba(185, 28, 28, 0.3);">
                                            Delete
                                        </button>
                                    </form>
                                    @endif
                                @else
                                    @if($isAdmin)
                                    <form action="{{ route('retailers.restore', $retailer->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-primary" style="height: 30px; padding: 0 10px; font-size: 12px;">
                                            Restore
                                        </button>
                                    </form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" style="padding: 24px; text-align: center; color: var(--text-muted);">
                            No retailers found.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($retailers->hasPages())
            <div style="padding: 12px 16px; border-top: 1px solid var(--border-color);">
                {{ $retailers->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
function toggleRetailerEdit(id, editing) {
    const lbl = document.getElementById('ret_label_' + id);
    const frm = document.getElementById('ret_edit_form_' + id);
    if (!lbl || !frm) return;
    lbl.style.display = editing ? 'none' : 'inline';
    frm.style.display = editing ? 'flex' : 'none';
}
</script>
@endpush
