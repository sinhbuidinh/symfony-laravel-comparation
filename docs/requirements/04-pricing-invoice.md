# Requirement 04 — Pricing Engine & Invoice

## Mục tiêu

Tính toán invoice từ labor, spare parts, discounts và tax. Kết quả invoice phải giữ snapshot lịch sử.

## Business rules

1. Money không dùng floating point.
2. Discount eligibility và thứ tự áp dụng phải xác định rõ.
3. Discount stacking phải được kiểm soát.
4. Tax calculation và rounding mode phải được tài liệu hóa.
5. Invoice line lưu snapshot description, quantity, unit price và line total.
6. Thay đổi catalogue price sau này không làm thay đổi invoice đã phát hành.
7. Một work order không được tạo invoice trùng nếu business rule yêu cầu một invoice chính.

## Functions

- `BuildPricingContext`: gather customer, work order, service lines, parts, membership and promotion data.
- `CalculateLabor`: calculate labor amount.
- `CalculateParts`: calculate parts amount from snapshots.
- `ApplyDiscounts`: apply eligible discounts in defined order.
- `CalculateTax`: apply configured tax policy.
- `GenerateInvoice`: calculate and persist invoice/lines atomically.
- `GetInvoice`: return historical invoice snapshot.
- `VoidInvoice`: enforce state and require audit reason.

## Strategy contract

```php
interface PricingStrategyInterface
{
    public function supports(PricingContext $context): bool;
    public function calculate(PricingContext $context): Money;
}
```

Baseline strategies:
- `StandardPricingStrategy`
- `MembershipPricingStrategy`
- `InsurancePricingStrategy`
- `PromotionPricingStrategy`

## Acceptance tests

- Correct subtotal, discount, tax, and total.
- Rounding boundary tests.
- Discount eligibility and stacking order.
- Invoice remains unchanged when catalogue price changes.
- Invalid discount combination is rejected.
- Invoice creation is atomic.
- Duplicate invoice creation is prevented according to the chosen rule.
