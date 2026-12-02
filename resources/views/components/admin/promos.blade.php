<?php

use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use App\Models\Promo;
use App\Models\User;
use App\Notifications\PromoNotification;

new class extends Component {
    use WithPagination;

    public string $filterStatus = 'all';
    public ?string $notice = null;

    // ---- Promo modal ----
    public bool $showPromoModal = false;
    public ?int $editingPromoId = null;
    public string $promoCode = '';
    public string $promoDescription = '';
    public string $promoType = 'percent';
    public string $promoValue = '';
    public string $promoMinPurchase = '';
    public string $promoMaxDiscount = '';
    public string $promoUsageLimit = '';
    public string $promoStartsAt = '';
    public string $promoEndsAt = '';
    public bool $promoIsActive = true;

    // ---- Delete confirm ----
    public bool $showDeleteConfirm = false;
    public ?int $deletePromoId = null;
    public ?string $deleteCode = null;

    public function mount(): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
        $this->notice = null;
    }

    /**
     * Promo yang benar-benar bisa dipakai sekarang:
     * aktif, sudah mulai, belum berakhir, dan kuota belum habis.
     */
    protected function applyActive($query)
    {
        return $query->where('is_active', true)
            ->where(fn($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
    }

    public function getStatsProperty(): array
    {
        return [
            'total' => Promo::count(),
            'active' => $this->applyActive(Promo::query())->count(),
            'expired' => Promo::whereNotNull('ends_at')->where('ends_at', '<', now())->count(),
            'used' => (int) Promo::sum('used_count'),
        ];
    }

    public function getPromosProperty()
    {
        return Promo::query()
            ->when($this->filterStatus === 'active', fn($q) => $this->applyActive($q))
            ->when($this->filterStatus === 'inactive', fn($q) => $q->where('is_active', false))
            ->when($this->filterStatus === 'expired', fn($q) => $q->whereNotNull('ends_at')->where('ends_at', '<', now()))
            ->orderByDesc('id')
            ->paginate(8);
    }

    // ---- PROMO CRUD ----

    public function openAddPromoModal(): void
    {
        $this->notice = null;
        $this->resetPromoForm();
        $this->showPromoModal = true;
    }

    public function openEditPromoModal(int $id): void
    {
        $this->notice = null;
        $promo = Promo::findOrFail($id);

        $this->editingPromoId = $promo->id;
        $this->promoCode = $promo->code;
        $this->promoDescription = (string) $promo->description;
        $this->promoType = $promo->type;
        $this->promoValue = (string) $promo->value;
        $this->promoMinPurchase = $promo->min_purchase > 0 ? (string) $promo->min_purchase : '';
        $this->promoMaxDiscount = $promo->max_discount !== null ? (string) $promo->max_discount : '';
        $this->promoUsageLimit = $promo->usage_limit !== null ? (string) $promo->usage_limit : '';
        $this->promoStartsAt = $promo->starts_at ? $promo->starts_at->format('Y-m-d\TH:i') : '';
        $this->promoEndsAt = $promo->ends_at ? $promo->ends_at->format('Y-m-d\TH:i') : '';
        $this->promoIsActive = (bool) $promo->is_active;

        $this->resetErrorBag();
        $this->showPromoModal = true;
    }

    public function closePromoModal(): void
    {
        $this->showPromoModal = false;
        $this->resetPromoForm();
    }

    protected function resetPromoForm(): void
    {
        $this->editingPromoId = null;
        $this->promoCode = '';
        $this->promoDescription = '';
        $this->promoType = 'percent';
        $this->promoValue = '';
        $this->promoMinPurchase = '';
        $this->promoMaxDiscount = '';
        $this->promoUsageLimit = '';
        $this->promoStartsAt = '';
        $this->promoEndsAt = '';
        $this->promoIsActive = true;
        $this->resetErrorBag();
    }

    /**
     * Kirim notifikasi promo baru ke semua pembeli (customer).
     * Pembeli yang mematikan "Promotions & Discounts" di Settings otomatis dilewati
     * (dicek di PromoNotification::via).
     * Promo nonaktif, belum mulai, atau sudah berakhir tidak diumumkan.
     */
    protected function notifyBuyers(Promo $promo): void
    {
        if (!$promo->is_active) {
            return;
        }

        if ($promo->starts_at && $promo->starts_at->isFuture()) {
            return;
        }

        if ($promo->ends_at && $promo->ends_at->isPast()) {
            return;
        }

        User::where('role', 'customer')->chunkById(200, function ($users) use ($promo) {
            Notification::send($users, new PromoNotification($promo));
        });
    }

    public function savePromo(): void
    {
        // Kode selalu huruf besar tanpa spasi di pinggir, jadi "zaki10" = "ZAKI10".
        $this->promoCode = strtoupper(trim($this->promoCode));

        $valueRules = ['required', 'integer', 'min:1'];
        if ($this->promoType === 'percent') {
            $valueRules[] = 'max:100';
        }

        $endsRules = ['nullable', 'date'];
        if ($this->promoStartsAt !== '') {
            $endsRules[] = 'after_or_equal:promoStartsAt';
        }

        $this->validate([
            'promoCode' => [
                'required',
                'alpha_dash:ascii',
                'max:30',
                Rule::unique('promos', 'code')->ignore($this->editingPromoId),
            ],
            'promoDescription' => ['nullable', 'string', 'max:255'],
            'promoType' => ['required', Rule::in(['percent', 'fixed'])],
            'promoValue' => $valueRules,
            'promoMinPurchase' => ['nullable', 'integer', 'min:0'],
            'promoMaxDiscount' => ['nullable', 'integer', 'min:1'],
            'promoUsageLimit' => ['nullable', 'integer', 'min:1'],
            'promoStartsAt' => ['nullable', 'date'],
            'promoEndsAt' => $endsRules,
        ], [
            'promoCode.required' => __('admin-promos.err_code_required'),
            'promoCode.alpha_dash' => __('admin-promos.err_code_format'),
            'promoCode.max' => __('admin-promos.err_code_max'),
            'promoCode.unique' => __('admin-promos.err_code_unique'),
            'promoDescription.max' => __('admin-promos.err_description_max'),
            'promoType.required' => __('admin-promos.err_type'),
            'promoType.in' => __('admin-promos.err_type'),
            'promoValue.required' => __('admin-promos.err_value_required'),
            'promoValue.integer' => __('admin-promos.err_value_integer'),
            'promoValue.min' => __('admin-promos.err_value_min'),
            'promoValue.max' => __('admin-promos.err_value_percent_max'),
            'promoMinPurchase.integer' => __('admin-promos.err_number'),
            'promoMinPurchase.min' => __('admin-promos.err_number'),
            'promoMaxDiscount.integer' => __('admin-promos.err_number'),
            'promoMaxDiscount.min' => __('admin-promos.err_number'),
            'promoUsageLimit.integer' => __('admin-promos.err_number'),
            'promoUsageLimit.min' => __('admin-promos.err_number'),
            'promoStartsAt.date' => __('admin-promos.err_date'),
            'promoEndsAt.date' => __('admin-promos.err_date'),
            'promoEndsAt.after_or_equal' => __('admin-promos.err_ends_after'),
        ]);

        $data = [
            'code' => $this->promoCode,
            'description' => trim($this->promoDescription) === '' ? null : trim($this->promoDescription),
            'type' => $this->promoType,
            'value' => (int) $this->promoValue,
            'min_purchase' => $this->promoMinPurchase === '' ? 0 : (int) $this->promoMinPurchase,
            // Maksimal potongan hanya berlaku untuk diskon persen.
            'max_discount' => ($this->promoType === 'percent' && $this->promoMaxDiscount !== '')
                ? (int) $this->promoMaxDiscount
                : null,
            'usage_limit' => $this->promoUsageLimit === '' ? null : (int) $this->promoUsageLimit,
            'starts_at' => $this->promoStartsAt === '' ? null : Carbon::parse($this->promoStartsAt),
            'ends_at' => $this->promoEndsAt === '' ? null : Carbon::parse($this->promoEndsAt),
            'is_active' => $this->promoIsActive,
        ];

        if ($this->editingPromoId) {
            Promo::findOrFail($this->editingPromoId)->update($data);
            $this->notice = __('admin-promos.notice_updated');
        } else {
            $promo = Promo::create($data);
            $this->notifyBuyers($promo);
            $this->notice = __('admin-promos.notice_created');
        }

        $this->closePromoModal();
    }

    public function toggleActive(int $id): void
    {
        $promo = Promo::findOrFail($id);
        $promo->update(['is_active' => !$promo->is_active]);

        $this->notice = $promo->is_active
            ? __('admin-promos.notice_activated')
            : __('admin-promos.notice_deactivated');
    }

    // ---- DELETE ----

    public function confirmDelete(int $id): void
    {
        $this->notice = null;
        $promo = Promo::findOrFail($id);
        $this->deletePromoId = $promo->id;
        $this->deleteCode = $promo->code;
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteConfirm = false;
        $this->deletePromoId = null;
        $this->deleteCode = null;
    }

    public function deleteConfirmed(): void
    {
        if ($this->deletePromoId) {
            Promo::destroy($this->deletePromoId);
            $this->notice = __('admin-promos.notice_deleted');
        }

        $this->cancelDelete();
    }
};
?>

<div>
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-promos.page_title') }}</h1>
            <p>{{ __('admin-promos.subtitle', ['total' => $this->stats['total'], 'active' => $this->stats['active']]) }}</p>
        </div>
        <button type="button" class="admin-btn-primary" wire:click="openAddPromoModal">
            <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
            {{ __('admin-promos.add_promo') }}
        </button>
    </div>

    @if($notice)
        <div class="admin-notice">{{ $notice }}</div>
    @endif

    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.3"/></svg></div>
            <div><div class="value">{{ $this->stats['total'] }}</div><div class="label">{{ __('admin-promos.stat_total') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9 12l2 2 4-4"/></svg></div>
            <div><div class="value">{{ $this->stats['active'] }}</div><div class="label">{{ __('admin-promos.stat_active') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></div>
            <div><div class="value">{{ $this->stats['expired'] }}</div><div class="label">{{ __('admin-promos.stat_expired') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 9h8M8 13h5"/></svg></div>
            <div><div class="value">{{ $this->stats['used'] }}</div><div class="label">{{ __('admin-promos.stat_used') }}</div></div>
        </div>
    </div>

    <div class="admin-filter-row">
        <div class="admin-filter-left">
            <select class="admin-mini-select" wire:model.live="filterStatus">
                <option value="all">{{ __('admin-promos.filter_all') }}</option>
                <option value="active">{{ __('admin-promos.filter_active') }}</option>
                <option value="inactive">{{ __('admin-promos.filter_inactive') }}</option>
                <option value="expired">{{ __('admin-promos.filter_expired') }}</option>
            </select>
        </div>
    </div>

    @if($this->promos->isEmpty())
        <div class="admin-empty">{{ __('admin-promos.no_promos') }}</div>
    @else
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>{{ __('admin-promos.col_code') }}</th>
                        <th>{{ __('admin-promos.col_discount') }}</th>
                        <th>{{ __('admin-promos.col_min') }}</th>
                        <th>{{ __('admin-promos.col_usage') }}</th>
                        <th>{{ __('admin-promos.col_period') }}</th>
                        <th>{{ __('admin-promos.col_status') }}</th>
                        <th>{{ __('admin-promos.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($this->promos as $promo)
                        @php
                            if (!$promo->is_active) {
                                $status = 'inactive';
                            } elseif ($promo->starts_at && now()->lt($promo->starts_at)) {
                                $status = 'scheduled';
                            } elseif ($promo->ends_at && now()->gt($promo->ends_at)) {
                                $status = 'expired';
                            } elseif ($promo->usage_limit !== null && $promo->used_count >= $promo->usage_limit) {
                                $status = 'full';
                            } else {
                                $status = 'active';
                            }
                        @endphp
                        <tr wire:key="promo-{{ $promo->id }}">
                            <td>
                                <span class="admin-promo-code">{{ $promo->code }}</span>
                                @if($promo->description)
                                    <div class="admin-promo-desc">{{ $promo->description }}</div>
                                @endif
                            </td>
                            <td>
                                <b>{{ $promo->type === 'percent' ? $promo->value . '%' : 'Rp ' . number_format($promo->value, 0, ',', '.') }}</b>
                                @if($promo->type === 'percent' && $promo->max_discount)
                                    <div class="admin-item-count">{{ __('admin-promos.max_short', ['amount' => number_format($promo->max_discount, 0, ',', '.')]) }}</div>
                                @endif
                            </td>
                            <td>{{ $promo->min_purchase > 0 ? 'Rp ' . number_format($promo->min_purchase, 0, ',', '.') : '-' }}</td>
                            <td>{{ $promo->used_count }} / {{ $promo->usage_limit ?? '∞' }}</td>
                            <td class="admin-promo-period">
                                <div>{{ __('admin-promos.starts_label') }}: {{ $promo->starts_at ? $promo->starts_at->translatedFormat('j M Y, H:i') : __('admin-promos.no_limit') }}</div>
                                <div class="muted">{{ __('admin-promos.ends_label') }}: {{ $promo->ends_at ? $promo->ends_at->translatedFormat('j M Y, H:i') : __('admin-promos.no_limit') }}</div>
                            </td>
                            <td><span class="admin-status-pill {{ $status }}">{{ __('admin-promos.status_' . $status) }}</span></td>
                            <td>
                                <div class="admin-promo-actions">
                                    <button type="button" class="admin-row-action" wire:click="toggleActive({{ $promo->id }})" title="{{ $promo->is_active ? __('admin-promos.deactivate') : __('admin-promos.activate') }}">
                                        <svg viewBox="0 0 24 24"><path d="M12 3v9"/><path d="M18.4 6.6a9 9 0 1 1-12.8 0"/></svg>
                                    </button>
                                    <button type="button" class="admin-row-action" wire:click="openEditPromoModal({{ $promo->id }})" title="{{ __('admin-promos.edit') }}">
                                        <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                                    </button>
                                    <button type="button" class="admin-row-action danger" wire:click="confirmDelete({{ $promo->id }})" title="{{ __('admin-promos.delete') }}">
                                        <svg viewBox="0 0 24 24"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0-1 14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2L4 6"/></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($this->promos->hasPages())
            <div class="admin-pagination">
                <div class="info">{{ __('admin-promos.pagination_info', ['from' => $this->promos->firstItem(), 'to' => $this->promos->lastItem(), 'total' => $this->promos->total()]) }}</div>
                {{ $this->promos->links('vendor.pagination.admin') }}
            </div>
        @endif
    @endif

    {{-- MODAL: PROMO --}}
    @if($showPromoModal)
        <div class="admin-modal-overlay">
            <div class="admin-modal-box">
                <div class="modal-head">
                    <h3>{{ $editingPromoId ? __('admin-promos.edit_promo') : __('admin-promos.add_promo') }}</h3>
                    <button type="button" class="admin-modal-close" wire:click="closePromoModal">
                        <svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="admin-field">
                    <label>{{ __('admin-promos.field_code') }}</label>
                    <input type="text" wire:model="promoCode" maxlength="30" style="text-transform:uppercase;" placeholder="{{ __('admin-promos.code_placeholder') }}">
                    <p class="admin-field-hint">{{ __('admin-promos.code_hint') }}</p>
                    @error('promoCode') <div class="admin-error-text">{{ $message }}</div> @enderror
                </div>

                <div class="admin-field">
                    <label>{{ __('admin-promos.field_description') }}</label>
                    <input type="text" wire:model="promoDescription" placeholder="{{ __('admin-promos.description_placeholder') }}">
                    @error('promoDescription') <div class="admin-error-text">{{ $message }}</div> @enderror
                </div>

                <div class="admin-field-grid">
                    <div class="admin-field">
                        <label>{{ __('admin-promos.field_type') }}</label>
                        <select wire:model.live="promoType">
                            <option value="percent">{{ __('admin-promos.type_percent') }}</option>
                            <option value="fixed">{{ __('admin-promos.type_fixed') }}</option>
                        </select>
                        @error('promoType') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                    <div class="admin-field">
                        <label>{{ __('admin-promos.field_value') }}</label>
                        <div class="admin-prefix-wrap">
                            <span>{{ $promoType === 'percent' ? '%' : 'Rp' }}</span>
                            <input type="number" min="1" wire:model="promoValue" placeholder="{{ $promoType === 'percent' ? '10' : '25000' }}">
                        </div>
                        @error('promoValue') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="admin-field-grid">
                    <div class="admin-field">
                        <label>{{ __('admin-promos.field_min_purchase') }}</label>
                        <div class="admin-prefix-wrap">
                            <span>Rp</span>
                            <input type="number" min="0" wire:model="promoMinPurchase" placeholder="0">
                        </div>
                        <p class="admin-field-hint">{{ __('admin-promos.min_purchase_hint') }}</p>
                        @error('promoMinPurchase') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                    <div class="admin-field">
                        <label>{{ __('admin-promos.field_usage_limit') }}</label>
                        <input type="number" min="1" wire:model="promoUsageLimit" placeholder="100">
                        <p class="admin-field-hint">{{ __('admin-promos.usage_limit_hint') }}</p>
                        @error('promoUsageLimit') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                </div>

                @if($promoType === 'percent')
                    <div class="admin-field">
                        <label>{{ __('admin-promos.field_max_discount') }}</label>
                        <div class="admin-prefix-wrap">
                            <span>Rp</span>
                            <input type="number" min="1" wire:model="promoMaxDiscount" placeholder="20000">
                        </div>
                        <p class="admin-field-hint">{{ __('admin-promos.max_discount_hint') }}</p>
                        @error('promoMaxDiscount') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                @endif

                <div class="admin-field-grid">
                    <div class="admin-field">
                        <label>{{ __('admin-promos.field_starts_at') }}</label>
                        <input type="datetime-local" wire:model="promoStartsAt">
                        @error('promoStartsAt') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                    <div class="admin-field">
                        <label>{{ __('admin-promos.field_ends_at') }}</label>
                        <input type="datetime-local" wire:model="promoEndsAt">
                        @error('promoEndsAt') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                </div>
                <p class="admin-field-hint" style="margin:-6px 0 16px;">{{ __('admin-promos.dates_hint') }}</p>

                <div class="admin-field">
                    <label class="admin-check-row">
                        <input type="checkbox" wire:model="promoIsActive">
                        {{ __('admin-promos.field_active') }}
                    </label>
                </div>

                <div class="admin-modal-actions">
                    <button type="button" class="admin-btn-secondary" wire:click="closePromoModal">{{ __('admin-promos.cancel') }}</button>
                    <button type="button" class="admin-btn-primary" wire:click="savePromo">{{ __('admin-promos.save_promo') }}</button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL: DELETE CONFIRM --}}
    @if($showDeleteConfirm)
        <div class="admin-modal-overlay">
            <div class="admin-modal-box" style="max-width:400px; text-align:center;">
                <h3 style="margin-bottom:12px;">{{ __('admin-promos.confirm_delete_title') }}</h3>
                <p style="font-size:13px; color:var(--muted); margin-bottom:6px;">{{ __('admin-promos.confirm_delete_desc', ['code' => $deleteCode]) }}</p>
                <div class="admin-modal-actions" style="justify-content:center;">
                    <button type="button" class="admin-btn-secondary" wire:click="cancelDelete">{{ __('admin-promos.cancel') }}</button>
                    <button type="button" class="admin-btn-primary" style="background:#E5636B; color:#fff;" wire:click="deleteConfirmed">{{ __('admin-promos.confirm_delete') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>