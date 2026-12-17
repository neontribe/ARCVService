@extends('service.layouts.app')
@section('content')

    <div id="container">
        @include('service.includes.sidebar')
        <div id="main-content">

            <h1>Add a batch of voucher codes</h1>
            @if (Session::get('error_message'))
                <div class="alert alert-danger">
                    {{ Session::get('error_message') }}
                </div>
            @endif

            <p>Use the form below to add a new batch of vouchers. Select an area, and then enter the starting and ending
                voucher code numbers.</p>

            <form role="form" method="POST" action="{{ route('admin.vouchers.storebatch') }}" class="styled-form">
                {!! csrf_field() !!}

                <div class="horizontal-container">
                    <div class="select">
                        <label for="sponsor_id">Area</label>
                        <select name="sponsor_id" id="sponsor_id"
                                class="{{ $errors->has('sponsor_id') ? 'has-error' : '' }}" required>
                            <option value="">Please select an area</option>
                            @foreach ($sponsors as $sponsor)
                                <option value="{{ $sponsor->id }}"
                                        @if( old('sponsor_id') == $sponsor->id ) SELECTED @endif >{{ $sponsor->name }}</option>
                            @endforeach
                        </select>
                        @if ($errors->has('sponsor_id')) <label for="sponsor_id"
                                                                class="alert-danger">{{ $errors->first('sponsor_id') }}</label> @endif
                    </div>

                    <div>
                        <label for="start" class="required">Starting voucher code</label>
                        <input type="text" id="start" name="start" value="{{ old('start') }}"
                               class="{{ $errors->has('start') ? 'error' : '' }}" required>
                        @if ($errors->has('start')) <label for="start"
                                                           class="alert-danger">{{ $errors->first('start') }}</label> @endif
                        @if ($errors->has('start-serial')) <label for="start"
                                                                  class="alert-danger">{{ $errors->first('start-serial') }}</label> @endif
                    </div>

                    <div>
                        <label for="end">Ending voucher code</label>
                        <input type="text" id="end" name="end" value="{{ old('end') }}"
                               class="{{ $errors->has('end') ? 'error' : '' }}" required>
                        @if ($errors->has('end')) <label for="end"
                                                         class="alert-danger">{{ $errors->first('end') }}</label> @endif
                        @if ($errors->has('end-serial')) <label for="start"
                                                                class="alert-danger">{{ $errors->first('end-serial') }}</label> @endif
                    </div>
                </div>

                <button type="submit" id="createVouchers">Create vouchers</button>
            </form>

            <div>
                <p>
                    Note: type the numbers exactly as they are printed on the vouchers, including any leading "0"s.
                    No "0"s are added for you.<br>
                    The start and end must be padded with "0"s in the same way.<br>
                    An area's vouchers must all be zero-padded to the same number of digits; the first batch sets this width.<br>
                    For example
                </p>
                <ul>
                    <li>
                        <span>in an area coded as "RAD", 0000001 becomes "RAD0000001"</span>
                    </li>
                    <li>
                        <span>in an area coded as "RVNT", 12 becomes "RVNT12", <strong>not</strong> "RVNT00012"</span>
                    </li>
                    <li>
                        <span>0000001 to 0000500 is accepted, as is 99990 to 100010</span>
                    </li>
                    <li>
                        <span>00001 to 0000500 is <strong>not</strong> accepted</span>
                    </li>
                </ul>
            </div>

        </div>
    </div>

@endsection
