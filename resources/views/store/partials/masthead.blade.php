<div class="header">
    @auth
        <div class="header-section">
            <form id="logout-form" action="{{ route('store.logout') }}" method="POST">
                @csrf
                <button type="submit" class="logout-button">Log out</button>
            </form>
        </div>
    @endauth

    <div class="header-section">
        <img src="{{ asset('store/assets/logo.png') }}" alt="Rose Vouchers for Fruit & Veg" class="logo">
    </div>

    @auth
        <div class="header-section">
            <ul>
                <li>User: {{ Auth::user()->name }}</li>

                @php($groupedCentres = Auth::user()->switchableCentresByProgramme())

                @if (Auth::user()->isAdminCentreUser() || Auth::user()->can('take-developer-actions'))
                    <li>Programme: {{ Auth::user()->centre->sponsor->programme_name }}</li>
                @endif

                <li>Centre:
                    @switch($groupedCentres->flatten(1)->count())
                        @case(0)
                            <span>Unknown</span>
                            @break
                        @case(1)
                            {{ Auth::user()->centre->name }}
                            @break
                        @default()
                            @php($currentCentreId = Auth::user()->centre->id)
                            <form
                                name="centreUserForm"
                                id="centre-select"
                                method="POST"
                                action="{{ route('store.session.put') }}"
                            >
                                @csrf
                                @method('PUT')
                                <select name="centre" onchange="document.centreUserForm.submit()">
                                    @foreach ($groupedCentres as $programme => $centres)
                                        @if ($groupedCentres->count() > 1)
                                            <optgroup label="{{ config('arc.programmes')[$programme] ?? $programme }}">
                                        @endif
                                        @foreach ($centres as $centre)
                                            <option
                                                value="{{ $centre->id }}"
                                                @selected($centre->id === $currentCentreId)
                                            >{{ $centre->name }}</option>
                                        @endforeach
                                        @if ($groupedCentres->count() > 1)
                                            </optgroup>
                                        @endif
                                    @endforeach
                                </select>
                            </form>
                    @endswitch
                </li>
            </ul>
        </div>
    @endauth
</div>

