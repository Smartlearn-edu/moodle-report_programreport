<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Arabic language strings for report_programreport.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'تقرير البرامج الأكاديمية';
$string['programreport:view'] = 'عرض تقرير البرامج الأكاديمية';
$string['programreport:viewall'] = 'عرض جميع البرامج في تقرير البرامج';
$string['privacy:metadata:preference:lastprogram'] = 'يحفظ معرّف آخر برنامج أكاديمي استعرضه المستخدم لتسهيل الرجوع إليه في الزيارة التالية.';

// General & Navigation.
$string['selectprogram'] = 'اختر البرنامج';
$string['selectprogram_help'] = 'اختر برنامجاً أكاديمياً أو تصنيف مقررات من Open LMS Programs أو MuTMS Programs أو تصنيفات المقررات لعرض مصفوفة أداء الطلاب عبر المقررات.';
$string['noprogramsfound'] = 'لم يتم العثور على برامج أكاديمية نشطة أو تصنيفات مقررات متاحة. يرجى التأكد من تفعيل وتهيئة إضافة البرامج (enrol_programs أو tool_muprog) أو وضع تصنيفات المقررات.';
$string['noprogramselected'] = 'يرجى اختيار برنامج أكاديمي من القائمة أعلاه لعرض تقرير المصفوفة.';
$string['nostudentsinprogram'] = 'لا يوجد طلاب يطابقون معايير البحث الحالية أو مسجلون في هذا البرنامج.';
$string['nocoursesinprogram'] = 'لم يتم ربط أي مقررات دراسية ضمن تسلسل هذا البرنامج حتى الآن.';
$string['eventreportviewed'] = 'تم عرض تقرير البرنامج';
$string['eventreportexported'] = 'تم تصدير تقرير البرنامج';

// KPI Metrics.
$string['kpi_totalstudents'] = 'إجمالي الطلاب';
$string['kpi_totalcourses'] = 'مقررات الخطة';
$string['kpi_completionrate'] = 'نسبة إتمام البرنامج';
$string['kpi_cohortaverage'] = 'متوسط الدفعة';

// Filters & Controls.
$string['search_placeholder'] = 'ابحث باسم الطالب أو الرقم الجامعي أو البريد...';
$string['filter_all'] = 'جميع الطلاب';
$string['filter_completed'] = 'أتموا البرنامج';
$string['filter_inprogress'] = 'قيد التقدم';
$string['filter_notstarted'] = 'لم يبدؤوا بعد';
$string['filter_status'] = 'الحالة';
$string['perpage'] = 'لكل صفحة';
$string['all'] = 'الكل';
$string['filter_button'] = 'تطبيق التصفية';
$string['reset_filters'] = 'إعادة تعيين الفلاتر';
$string['filter_cohort'] = 'الفوج';
$string['filter_cohort_all'] = 'جميع الأفواج';
$string['filter_group'] = 'المجموعة';
$string['filter_group_all'] = 'جميع المجموعات';
$string['program_search_placeholder'] = 'ابحث عن برنامج أو تصنيف...';
$string['program_search_noresults'] = 'لم يتم العثور على برامج أو تصنيفات مطابقة';
$string['source_enrol_programs'] = 'برامج Open LMS';
$string['source_tool_muprog'] = 'برامج MuTMS';
$string['source_category'] = 'تصنيفات المقررات';
$string['sortby'] = 'الفرز حسب {$a}';
$string['sort_asc'] = 'تصاعدي';
$string['sort_desc'] = 'تنازلي';

// Table Columns & Data.
$string['student'] = 'الطالب';
$string['idnumber'] = 'الرقم التعريفي';
$string['email'] = 'البريد الإلكتروني';
$string['completedcourses'] = 'المكتملة';
$string['progavg'] = 'معدل البرنامج';
$string['progstatus'] = 'حالة البرنامج';
$string['courseaverages'] = 'متوسط المقررات';
$string['passrate'] = 'نسبة النجاح';
$string['completedcount'] = 'عدد المكتملين';
$string['showingstudents'] = 'عرض {$a->from}–{$a->to} من أصل {$a->total} طالب';
$string['filteredcount'] = 'نتائج التصفية: {$a->filtered} من {$a->total} طالب';
$string['passrate_tooltip'] = 'نجح {$a->passed} من أصل {$a->graded} تم تقييمهم ({$a->enrolled} مسجلون)';

// Pagination Accessibility.
$string['pagination_aria'] = 'التنقل بين صفحات مصفوفة البرنامج';
$string['pagination_first'] = 'الصفحة الأولى';
$string['pagination_previous'] = 'الصفحة السابقة';
$string['pagination_next'] = 'الصفحة التالية';
$string['pagination_last'] = 'الصفحة الأخيرة';

// Status labels & badges.
$string['status_completed'] = 'مكتمل';
$string['status_inprogress'] = 'قيد التقدم';
$string['status_notstarted'] = 'لم يبدأ';
$string['status_passed'] = 'ناجح';
$string['status_failed'] = 'راسب';
$string['status_notenrolled'] = 'غير مسجل';

// Exports.
$string['export'] = 'تصدير';
$string['export_excel'] = 'تصدير إلى Excel (.xlsx)';
$string['export_csv'] = 'تصدير إلى CSV';
$string['export_pdf'] = 'تصدير إلى PDF (أفقي)';
$string['exportmeta_generated'] = 'تاريخ الإنشاء: {$a}';

// Tooltips & Links.
$string['viewstudentreport'] = 'عرض تقرير درجات الطالب';
$string['viewcourse'] = 'عرض المقرر';
$string['gradeitemdetails'] = 'الدرجة: {$a->rawgrade} / {$a->rawgrademax} (درجة النجاح: {$a->gradepass})';
$string['scalegradeitemdetails'] = 'درجة المقياس: {$a->scalevalue} (النجاح: {$a->gradepass})';
$string['completedon'] = 'اكتمل في {$a}';
$string['sticky_columns_hint'] = 'مرّر أفقياً لاستعراض جميع المقررات. يبقى عمود الطالب مثبتاً.';

// Admin Settings.
$string['brandingsettings'] = 'إعدادات الهوية والشعار';
$string['brandingsettingsdesc'] = 'ارفع شعار مؤسستك واختر ألوان الهوية لرأس التقرير والشارات وملفات التصدير.';
$string['inheritstudentgradesbranding'] = 'توريث الهوية البصرية من تقرير درجات الطالب';
$string['inheritstudentgradesbrandingdesc'] = 'عند التفعيل، يتم استخدام الشعار والألوان المضبوطة في report_studentgrades إن توفرت قبل الرجوع إلى إعدادات تقرير البرامج.';
$string['reportlogo'] = 'شعار رأس التقرير';
$string['reportlogodesc'] = 'ارفع صورة شعار نقطية (PNG أو JPG أو GIF) للظهور في رأس الصفحة وملفات PDF.';
$string['colorsettings'] = 'إعدادات لوحة الألوان';
$string['colorsettingsdesc'] = 'خصص ألوان الهوية وحالات التقييم عبر الويب وملفات Excel وPDF.';
$string['headerprimarycolor'] = 'اللون الرئيسي للرأس';
$string['headerprimarycolordesc'] = 'لون الهوية الرئيسي لعناوين التقرير وإبرازات الجداول والتصدير.';
$string['headersecondarycolor'] = 'اللون الثانوي للرأس';
$string['headersecondarycolordesc'] = 'لون التمييز الثانوي المستخدم في ملفات التصدير.';
$string['gradeexcellentcolor'] = 'لون حالة مكتمل';
$string['gradeexcellentcolordesc'] = 'لون شارة المقررات التي أتمّها الطالب.';
$string['gradegoodcolor'] = 'لون حالة ناجح';
$string['gradegoodcolordesc'] = 'لون شارة المقررات التي حقق فيها الطالب درجة النجاح.';
$string['gradepasscolor'] = 'لون حالة قيد التقدم';
$string['gradepasscolordesc'] = 'لون شارة المقررات النشطة التي ما زالت قيد الدراسة.';
$string['gradefailcolor'] = 'لون حالة راسب';
$string['gradefailcolordesc'] = 'لون شارة المقررات التي تقل عن درجة النجاح المعتمدة.';

// Course Category Mode Settings.
$string['categorysettings'] = 'إعدادات وضع تصنيفات المقررات';
$string['categorysettingsdesc'] = 'تهيئة ما إذا كانت تصنيفات المقررات القياسية في مودل تظهر بجانب البرامج الأكاديمية كنطاقات تقرير قابلة للاختيار.';
$string['enablecategories'] = 'تفعيل تصنيفات المقررات';
$string['enablecategoriesdesc'] = 'عند التفعيل، يمكن اختيار تصنيفات المقررات المرئية التي تحتوي على مقررات كنطاق منهج بديل.';
$string['includesubcategories'] = 'تضمين التصنيفات الفرعية';
$string['includesubcategoriesdesc'] = 'تضمين المقررات الموجودة داخل التصنيفات الفرعية عند اختيار تصنيف رئيسي.';
$string['maxcategorycourses'] = 'الحد الأقصى للمقررات في التصنيف';
$string['maxcategorycoursesdesc'] = 'تحديد الحد الأقصى لعدد المقررات المحمّلة في مصفوفة تصنيف واحد (0 = بلا حد) لتجنب تضخم عرض المصفوفة.';
