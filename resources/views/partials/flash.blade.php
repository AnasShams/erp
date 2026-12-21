@if (session('success'))
    <div class="flash success">{{ __(session('success')) }}</div>
@endif
@if (session('error'))
    <div class="flash error" role="alert">{{ __(session('error')) }}</div>
@endif
@if ($errors->any() && ! request()->routeIs('login'))
    <div class="flash error" role="alert">{{ __('Please fix the highlighted problems and try again.') }}</div>
@endif
