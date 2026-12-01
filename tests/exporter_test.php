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
 * PHPUnit tests for exporter CSV sanitization.
 *
 * @package     report_programreport
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \report_programreport\exporter
 */

namespace report_programreport;

/**
 * Unit tests for exporter helpers.
 */
final class exporter_test extends \basic_testcase {
    /**
     * Verify formula-prefixed strings are neutralized while safe text and dashes pass cleanly.
     *
     * @return void
     */
    public function test_sanitize_csv_cell_neutralizes_formula_prefixes(): void {
        $this->assertSame("'=SUM(A1:A5)", exporter::sanitize_csv_cell('=SUM(A1:A5)'));
        $this->assertSame("'+cmd|'/C calc'!A0", exporter::sanitize_csv_cell("+cmd|'/C calc'!A0"));
        $this->assertSame("'-10+5", exporter::sanitize_csv_cell('-10+5'));
        $this->assertSame("'@SUM(1,2)", exporter::sanitize_csv_cell('@SUM(1,2)'));
        $this->assertSame("'\tmalicious", exporter::sanitize_csv_cell("\tmalicious"));
        $this->assertSame("'\rmalicious", exporter::sanitize_csv_cell("\rmalicious"));

        $this->assertSame('-', exporter::sanitize_csv_cell('-'));
        $this->assertSame('', exporter::sanitize_csv_cell(''));
        $this->assertSame('Ahmad Al-Mansoor', exporter::sanitize_csv_cell('Ahmad Al-Mansoor'));
        $this->assertSame('85.5%', exporter::sanitize_csv_cell('85.5%'));
    }

    /**
     * Verify zero-indexed Excel column letters convert accurately past Z and ZZ.
     *
     * @return void
     */
    public function test_excel_col_letter(): void {
        $this->assertSame('A', exporter::excel_col_letter(0));
        $this->assertSame('Z', exporter::excel_col_letter(25));
        $this->assertSame('AA', exporter::excel_col_letter(26));
        $this->assertSame('AB', exporter::excel_col_letter(27));
        $this->assertSame('ZZ', exporter::excel_col_letter(701));
        $this->assertSame('AAA', exporter::excel_col_letter(702));
    }
}
