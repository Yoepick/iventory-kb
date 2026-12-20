<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Warehouse extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
        'department_id',
        'bc_doc_type',
        'location',
        'description',
        'is_bonded',
        'is_mrp_included',
        'is_active',
    ];

    protected $casts = [
        'is_bonded' => 'boolean',
        'is_mrp_included' => 'boolean',
        'is_active' => 'boolean',
    ];

    public const TYPES = [
        'RAW_MATERIAL'   => 'Bahan Baku',
        'WIP'            => 'WIP / Produksi',
        'FINISHED_GOODS' => 'Finish Goods',
        'SCRAP'          => 'Scrap / Reject',
        'IT'             => 'Gudang IT',
        'NON_PRODUCTION' => 'Non-Produksi (Listrik/Umum)',
        'SPAREPART'      => 'Sparepart & Maintenance',
        'CONSUMABLE'     => 'Consumable',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'warehouse_admins', 'warehouse_id', 'employee_id')
            ->withPivot('is_primary')
            ->withTimestamps();
    }
}