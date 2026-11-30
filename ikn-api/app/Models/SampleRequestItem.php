<?php

namespace App\Models;

use App\Models\Concerns\IsRequestItem;

class SampleRequestItem extends Model
{
    use IsRequestItem;

    protected $fillable = ['sample_request_id', 'product_id', 'product_slug', 'product_name', 'quantity', 'unit', 'spec_note', 'sort_order'];

    public function sampleRequest()
    {
        return $this->belongsTo(SampleRequest::class);
    }
}
