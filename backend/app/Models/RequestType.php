<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RequestType extends Model
{
    protected $fillable = [
        'type_name',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(Request::class);
    }

    public function workflowRuleSet(): HasOne
    {
        return $this->hasOne(WorkflowRuleSet::class);
    }

    public function formSchema(): HasOne
    {
        return $this->hasOne(RequestFormSchema::class);
    }

    public function workflows(): HasMany
    {
        return $this->hasMany(Workflow::class);
    }
}
