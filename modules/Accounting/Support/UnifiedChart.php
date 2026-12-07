<?php

namespace Modules\Accounting\Support;

/**
 * A chart of accounts on the main headings of the Iraqi Unified Accounting System (النظام المحاسبي الموحد):
 * 1 assets, 2 liabilities and equity (sources of funds), 3 expenses (uses), 4 revenues.
 * Two-digit groups follow the system (11 fixed assets, 13 inventory, 16 debtors, 18 cash, 21 capital,
 * 22 reserves, 23 allowances, 26 creditors, 31 wages, 32 commodity supplies, 33 service supplies,
 * 36 goods bought for resale, 37 depreciation, 39 other expenses, 41 current-activity revenue, 49 other revenue);
 * the detailed accounts below them are a starting point the accountant may rename or recode.
 * `key` marks the accounts automatic entries post to.
 *
 * @return list<array{code: string, name: string, type: string, parent: ?string, key?: string}>
 */
final class UnifiedChart
{
    public const TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

    public static function accounts(): array
    {
        $a = fn (string $code, string $name, string $type, ?string $parent = null, ?string $key = null) => compact('code', 'name', 'type', 'parent', 'key');

        return [
            $a('1', 'الموجودات', 'asset'),
            $a('11', 'الموجودات الثابتة', 'asset', '1'),
            $a('112', 'المباني والإنشاءات', 'asset', '11'),
            $a('113', 'الآلات والمعدات', 'asset', '11'),
            $a('114', 'وسائط النقل والانتقال', 'asset', '11'),
            $a('116', 'الأثاث وأجهزة المكاتب', 'asset', '11'),
            $a('13', 'المخزون', 'asset', '1'),
            $a('136', 'بضائع بغرض البيع', 'asset', '13', 'inventory'),
            $a('16', 'المدينون', 'asset', '1'),
            $a('161', 'الزبائن (مدينو النشاط الجاري)', 'asset', '16', 'receivable'),
            $a('166', 'حسابات مدينة متنوعة', 'asset', '16'),
            $a('18', 'النقود', 'asset', '1'),
            $a('181', 'نقدية في الصندوق', 'asset', '18', 'cash'),
            $a('1812', 'نقدية بالدولار في الصندوق', 'asset', '18', 'cash_foreign'),
            $a('183', 'نقدية لدى المصارف', 'asset', '18', 'bank'),
            $a('185', 'مبالغ قيد التحصيل (بطاقات ومحافظ إلكترونية)', 'asset', '18', 'clearing'),

            $a('2', 'المطلوبات وحقوق الملكية', 'liability'),
            $a('21', 'رأس المال', 'equity', '2', 'capital'),
            $a('22', 'الاحتياطيات', 'equity', '2'),
            $a('226', 'الفائض المتراكم', 'equity', '22', 'retained'),
            $a('23', 'التخصيصات', 'liability', '2'),
            $a('231', 'تخصيص الاندثار المتراكم', 'liability', '23'),
            $a('26', 'الدائنون', 'liability', '2'),
            $a('261', 'المجهزون', 'liability', '26', 'payables'),
            $a('266', 'حسابات دائنة متنوعة', 'liability', '26'),
            $a('2661', 'الضرائب المستحقة على المبيعات', 'liability', '266', 'tax'),
            $a('2662', 'إكراميات مستحقة للموظفين', 'liability', '266', 'tips'),
            $a('2663', 'أرصدة بطاقات الهدايا والزبائن', 'liability', '266', 'stored_value'),
            $a('2664', 'رواتب مستحقة', 'liability', '266', 'salaries_payable'),

            $a('3', 'المصروفات', 'expense'),
            $a('31', 'الرواتب والأجور', 'expense', '3', 'salaries'),
            $a('32', 'المستلزمات السلعية', 'expense', '3', 'supplies'),
            $a('33', 'المستلزمات الخدمية', 'expense', '3'),
            $a('331', 'الإيجارات', 'expense', '33'),
            $a('332', 'الكهرباء والماء والمولدة', 'expense', '33'),
            $a('333', 'الاتصالات والإنترنت', 'expense', '33'),
            $a('334', 'الصيانة', 'expense', '33'),
            $a('36', 'مشتريات بضائع بغرض البيع', 'expense', '3'),
            $a('361', 'كلفة البضاعة المباعة', 'expense', '36', 'cogs'),
            $a('37', 'الاندثارات والإطفاءات', 'expense', '3'),
            $a('39', 'المصروفات الأخرى', 'expense', '3'),
            $a('391', 'خصومات وولاء الزبائن', 'expense', '39', 'loyalty'),

            $a('4', 'الإيرادات', 'income'),
            $a('41', 'إيرادات النشاط الجاري', 'income', '4'),
            $a('411', 'مبيعات البضائع', 'income', '41', 'sales'),
            $a('412', 'إيراد رسم الخدمة', 'income', '41', 'service'),
            $a('49', 'الإيرادات الأخرى', 'income', '4'),
            $a('491', 'فروقات التقريب والعملة', 'income', '49', 'rounding'),
        ];
    }
}
