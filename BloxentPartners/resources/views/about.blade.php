<section class="bx bx-page" style="padding-block: 0 1.5rem">
    @include('bxpartners::kit')
    <div class="bx-box bx-stack is-close">
        <h2 class="bx-head">{{ $shop->name }}</h2>
        @if ($shop->about)<p class="bx-text" style="white-space: pre-line">{{ $shop->about }}</p>@endif
        @if ($shop->mail)<p><a class="bx-link" href="mailto:{{ $shop->mail }}"><bdi dir="ltr">{{ $shop->mail }}</bdi></a></p>@endif
    </div>
</section>
