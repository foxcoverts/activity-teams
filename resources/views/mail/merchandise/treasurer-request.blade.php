<x-mail::message>
{{ __('Dear Treasurer,') }}

@if ($isUpdate)
{{ __('Please can you update the invoice for the below items. The amount due has changed.') }}
@else
{{ __('Please can you raise an invoice for the below items.') }}
@endif

**{{ __('Invoice') }}:** {{ $member?->name ?? __('Unknown') }}@if (filled($member?->email)) &lt;{{ $member->email }}&gt;@endif

<x-mail::table>
| {{ __('Description') }} | {{ __('Amount') }} |
| --- | ---: |
@foreach ($billableLines as $line)
| {{ $line['description'] }} | {{ $line['total'] }} |
@endforeach
@if ($showSubtotalRows)
| {{ __('Sub-total') }} | {{ $itemsSubtotalLabel }} |
@endif
@if ($hasVat)
| {{ $vatLabel }} | {{ $vatAmountLabel }} |
@endif
@if ($hasOrderDiscount)
| {{ __('Discount') }} | −{{ $orderDiscountLabel }} |
@endif
| **{{ __('Total') }}** | **{{ $amountDueLabel }}** |
</x-mail::table>

{{ __('Thanks,') }}  
{{ $actor->name }}
</x-mail::message>
