<div class="card mb-4">
    <div class="card-body">
        <h5>რეკლამები და UTM კამპანიების ატრიბუცია</h5>
        <p class="text-muted small mb-3">Meta / Facebook / Instagram / Google და UTM ბმულებიდან მოსული სესიები, კალათები და შეკვეთები (COD და ბარათი ცალ-ცალკე).</p>

        @if (!config('storefront_analytics.attribution_enabled'))
            <div class="alert alert-info">ვიზიტების ატრიბუცია გამორთულია (`STOREFRONT_ATTRIBUTION_ENABLED=true` საჭიროებს ჩართვას).</div>
        @endif

        @if (empty($campaignReport['available']))
            <p class="mb-0 text-muted">კამპანიების ატრიბუციის სვეტები ჯერ არ არის მიგრირებული.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>წყარო</th>
                            <th>კამპანია</th>
                            <th>რეკლამა (Content)</th>
                            <th>სესიები</th>
                            <th>გვერდები</th>
                            <th>კალათა</th>
                            <th>Checkout</th>
                            <th>შეკვეთები</th>
                            <th>COD / ბარათი</th>
                            <th>კონვერსია</th>
                            <th>ჯამი (GEL)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($campaignReport['rows'] ?? [] as $row)
                            <tr>
                                <td>
                                    <strong>{{ $row['campaign_source'] }}</strong>
                                    @if(!empty($row['campaign_medium']))
                                        <span class="text-muted small">({{ $row['campaign_medium'] }})</span>
                                    @endif
                                </td>
                                <td>{{ $row['campaign_name'] ?: '—' }}</td>
                                <td class="small">{{ $row['campaign_content'] ?: '—' }}</td>
                                <td>{{ number_format($row['sessions']) }}</td>
                                <td>{{ number_format($row['page_views']) }}</td>
                                <td>{{ $row['cart_sessions'] }}</td>
                                <td>{{ $row['checkout_sessions'] }}</td>
                                <td>{{ $row['orders'] }}</td>
                                <td class="text-nowrap">{{ $row['cod_orders'] }} / {{ $row['paid_orders'] }}</td>
                                <td>{{ $row['order_conversion'] }}%</td>
                                <td class="text-nowrap">{{ number_format($row['gross_order_value'], 2) }} ₾</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-muted py-3">ამ პერიოდში UTM ან სოციალური რეკლამის სესიები ჯერ არ არის აღრიცხული.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if(!empty($campaignReport['recent_orders']))
                <h6 class="mt-4">ბოლო შეკვეთები რეკლამებიდან</h6>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>შეკვეთა</th>
                                <th>წყარო</th>
                                <th>კამპანია</th>
                                <th>გადახდა</th>
                                <th>სტატუსი</th>
                                <th>თანხა</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($campaignReport['recent_orders'] as $order)
                                <tr>
                                    <td><a href="{{ route('admin.orders.show', $order['id']) }}">{{ $order['order_number'] }}</a></td>
                                    <td>{{ $order['campaign_source'] }}</td>
                                    <td>{{ $order['campaign_name'] ?: '—' }}</td>
                                    <td>{{ (int) $order['payment_type'] === 2 ? 'COD' : 'ბარათი' }} ({{ $order['payment_status'] }})</td>
                                    <td>{{ $order['status'] }}</td>
                                    <td class="text-nowrap">{{ number_format((float) $order['total_amount'], 2) }} {{ strtoupper($order['currency'] ?: 'GEL') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>
</div>
