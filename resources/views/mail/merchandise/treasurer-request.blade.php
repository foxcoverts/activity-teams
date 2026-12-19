<x-mail::message>
{{ __('Dear Treasurer,') }}

@if ($isUpdate)
{{ __('The member has changed their order and the amount due is now different. Please can you help sort out the payment difference for the items below?') }}
@else
{{ __('Please can you arrange payment for the below items.') }}
@endif

**{{ __('Member') }}:** {{ $member?->name ?? __('Unknown') }}@if (filled($member?->email)) &lt;{{ $member->email }}&gt;@endif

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

{{ __('Thanks,') }}<br>
{{ $actor->name }}
</x-mail::message>
