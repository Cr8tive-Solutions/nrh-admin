{{-- Customer + period picker. Submits to the index, which redirects to the chosen customer's statement. --}}
<div class="bg-white rounded-lg border border-gray-200 px-4 py-3 mb-4">
    <form method="GET" action="{{ route('statements.index') }}" class="flex flex-wrap items-end gap-3">
        <label class="flex flex-col gap-1 text-xs text-gray-500">
            Customer
            <select name="customer_id" required class="border border-gray-300 rounded-md px-3 py-1.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 w-72">
                <option value="">Select a customer…</option>
                @foreach($customers as $c)
                <option value="{{ $c->id }}" @selected(isset($customer) && $customer->id === $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1 text-xs text-gray-500">
            From
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="border border-gray-300 rounded-md px-3 py-1.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-emerald-600">
        </label>
        <label class="flex flex-col gap-1 text-xs text-gray-500">
            To
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="border border-gray-300 rounded-md px-3 py-1.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-emerald-600">
        </label>
        <button type="submit" class="nrh-btn nrh-btn-primary">View Statement</button>
    </form>
</div>
