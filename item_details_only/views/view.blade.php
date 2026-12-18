@extends('themes.basic.items.layout')
@section('title', $item->getTranslatedName())
@section('breadcrumbs', Breadcrumbs::render('items.view', $item))
@section('breadcrumbs_schema', Breadcrumbs::view('breadcrumbs::json-ld', 'items.view', $item))
@section('og_image', $item->getImageLink())
@section('description', shorterText(strip_tags($item->getTranslatedDescription()), 155))
@section('keywords', $item->getTranslatedTags()->implode(', '))
@section('content')
    <div
        class="description {{ @$settings->item->reviews_status || @$settings->item->comments_status || @$settings->item->changelogs_status ? 'border-top pt-3' : '' }}">
        <div class="item-single-paragraph">
            {!! isset($isTranslated) && $isTranslated && isset($translation) ? $translation->description : $item->description !!}
        </div>
    </div>
    @push('schema')
        {!! schema($__env, 'item', ['item' => $item]) !!}
    @endpush
@endsection

@section('meta_pixel')
    <script>
      fbq('track', 'ViewContent', {
        content_name: '{{$item->name}}',
        content_ids: ['{{$item->id}}'],
        content_type: 'product',
        value: {{$item->total_sales_amount}},
        currency: '{{defaultCurrency()->code}}'
      });
    </script>
    <script>
        function triggerMetaPixelAddToCart() 
        {
            fbq('track', 'AddToCart', {
              content_name: '{{$item->name}}',
              content_ids: ['{{$item->id}}'],
              content_type: 'product',
              value: {{$item->total_sales_amount}},
              currency: '{{defaultCurrency()->code}}'
            });
        }
    </script>
@endsection