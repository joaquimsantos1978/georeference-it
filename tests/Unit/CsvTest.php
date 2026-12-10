<?php

namespace Tests\Unit;

use App\Support\Csv;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    public function test_formula_leading_text_is_prefixed(): void
    {
        $values = [
            '=1+1', '+1+1', '-1+1', '@SUM(A1)', "\tx", "\rx", "\nx",
            '＝1+1', '＋1', '－1', '＠SUM(A1)', "=1\xff", '-12.5 km north of town', "-12.5\n",
        ];

        foreach ($values as $value) {
            $this->assertSame("'" . $value, Csv::neutralize($value));
        }
    }

    public function test_formulas_after_a_semicolon_or_line_break_are_prefixed(): void
    {
        $expected = [
            'x;=1+1'       => "x;'=1+1",
            'x;;@a'        => "x;;'@a",
            'x;""=1'       => "x;'\"\"=1",
            "x\r\n=1"      => "x\r\n'=1",
            "x\n- item"    => "x\n'- item",
            "=a;+b\n＝c"   => "'=a;'+b\n'＝c",
            // Nothing to neutralize
            "a; b = c"     => "a; b = c",
            "one\r\ntwo"   => "one\r\ntwo",
        ];

        foreach ($expected as $value => $result) {
            $this->assertSame($result, Csv::neutralize($value));
        }
    }

    public function test_no_cell_starts_a_formula_when_split_on_semicolons(): void
    {
        $handle = fopen('php://memory', 'w+');
        Csv::writeRow($handle, ['a b', 'x;=1+1', 'y;"=2', "z\n=3", "w\r\n@4", 'v;', '-9.1393']);
        rewind($handle);

        while (($cells = fgetcsv($handle, null, ';', '"', '')) !== false) {
            foreach ($cells as $cell) {
                $this->assertDoesNotMatchRegularExpression('/^[=+\-@\t]/', (string) $cell);
            }
        }
        fclose($handle);
    }

    public function test_numbers_and_ordinary_values_are_untouched(): void
    {
        $values = [
            '-38.7223000', '-9.1393', '+12', '-.5', '-1.2E-5', -38.7223, -9, 0, null, '',
            'Lisbon', 'a = b', 'name@example.org', "'already quoted",
        ];

        foreach ($values as $value) {
            $this->assertSame($value, Csv::neutralize($value));
        }
    }

    public function test_backslash_quote_cannot_open_a_new_cell(): void
    {
        $row = ['x\\",=1+1,\\"', '=2', '-9.1393'];

        $handle = fopen('php://memory', 'w+');
        Csv::writeRow($handle, $row);
        rewind($handle);

        // Read back as a spreadsheet does: quotes are escaped only by doubling.
        $this->assertSame(['x\\",=1+1,\\"', "'=2", '-9.1393'], fgetcsv($handle, null, ',', '"', ''));
        fclose($handle);
    }
}
