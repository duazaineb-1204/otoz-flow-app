<?php

namespace App\Http\Requests\Inspection;

use App\Models\ReauctionRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The re-auction sale: a local sale needs a buyer or a dealer, an auction
 * site sale needs the site (reference validateSaleMethodFields).
 */
class ReauctionSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('car'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sale_method' => ['required', Rule::in(ReauctionRecord::METHODS)],
            'buyer_name' => ['nullable', 'string', 'max:255'],
            'dealer_id' => ['nullable', 'integer', Rule::exists('dealers', 'id')],
            'auction_site_id' => ['nullable', 'integer', Rule::exists('auction_sites', 'id'), 'required_if:sale_method,'.ReauctionRecord::METHOD_AUCTION],
            'lot_no' => ['nullable', 'string', 'max:40'],
            'sale_price' => ['required', 'array'],
            'sale_price.amount' => ['required', 'numeric', 'min:0', 'max:99999999999'],
            'sale_price.currency' => ['required', Rule::in(array_keys(config('flow.currencies')))],
            'sale_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('flow.timezone'))->toDateString()],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('sale_method') === ReauctionRecord::METHOD_LOCAL
                && blank($this->input('buyer_name')) && blank($this->input('dealer_id'))) {
                $validator->errors()->add('buyer_name', __('inspection.buyer_needed'));
            }
        }];
    }
}
