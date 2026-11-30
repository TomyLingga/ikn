<?php

namespace App\Models;

use App\Models\Concerns\IsRequestItem;

class QuoteRequestItem extends Model
{
    use IsRequestItem;

    protected $fillable = ['quote_request_id', 'product_id', 'product_slug', 'product_name', 'quantity', 'unit', 'spec_note', 'sort_order'];

    public function quoteRequest()
    {
        return $this->belongsTo(QuoteRequest::class);
    }
}
