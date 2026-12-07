# 0015: Staff attendance and commissions, serial numbers and warranty

## Staff (`modules/Staff`)
Employees clock in and out at a register with their own PIN (`POST /pos/attendance/clock`, permission
`attendance.clock`, checked through `Approvals::approverByPin` so wrong PINs lock the same way). The register's
logged-in cashier does not matter: one shared tablet serves the whole shift. A second clock closes the open entry.
Managers fix forgotten clock-outs on **Attendance**; every edit and delete is audited.

`staff_profiles` keeps the commission percent, monthly salary and phone. `RecordCommission` listens to `OrderPaid`
and writes one `staff_commissions` row per order (idempotent by `order_id`): base = sum of line subtotals
(after discounts, before tax and service), at the percent of that day. Refunds are orders too, so their negative
base takes the commission back. The **Staff** page sums hours, days, sales and commission per month.
Iraqi shops pay a fixed monthly salary plus commission; payroll itself (deductions, payslips) stays out of scope.

## Serial numbers and warranty (`modules/Serials`)
A product is tracked when it has a `serial_products` row (with warranty months). The cashier screen gets the list
through `pos.bootstrap` and asks for one serial or IMEI per unit as soon as the product is added (scanner or typing).
Orders gained a generic `serials` json column on `pos_order_lines` and two extension points that other modules may
use too: `pos.payChecks` (a check that stops the payment and shows why) and a `LineInfo` slot under each order line.
Receipts print the serials and the warranty end date (`S/N`, `Warranty until` labels).

`TrackSoldSerials` (on `OrderPaid`) marks each unit sold with its order, customer and warranty end; a refund marks it
returned. Phone shops in Iraq usually type the IMEI only at the sale, so an unknown serial is created on the spot
instead of rejecting an offline order; units can also be received in bulk (one per line) on **Serial numbers &
warranty**. A unit sold twice is audited (`serial.sold_twice`) rather than refused, for the same reason.
Warranty lookup by serial is on the admin page and at `GET /pos/serials/lookup` (also `/api/v1`).
