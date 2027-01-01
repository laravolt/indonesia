<?php

namespace Laravolt\Indonesia\Test;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Laravolt\Indonesia\Models\City;
use Laravolt\Indonesia\Models\District;
use Laravolt\Indonesia\Models\Province;
use Laravolt\Indonesia\Models\Village;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class RelationNamesTest extends TestCase
{
    public static int $calls = 0;

    public static function record(): void
    {
        self::$calls++;
    }

    public function setUp(): void
    {
        parent::setUp();

        self::$calls = 0;
        config()->set('cache.default', 'array');

        Province::create(['code' => '11', 'name' => 'ACEH']);
        City::create(['code' => '1101', 'province_code' => '11', 'name' => 'KOTA CONTOH']);
        District::create(['code' => '1101010', 'city_code' => '1101', 'name' => 'KECAMATAN CONTOH']);
        Village::create(['code' => '1101010001', 'district_code' => '1101010', 'name' => 'DESA SATU']);
        Village::create(['code' => '1101010002', 'district_code' => '1101010', 'name' => 'DESA DUA']);
    }

    public static function unknownRelations(): array
    {
        $callback = self::class.'::record';

        return [
            ['findVillage', 'truncate'],
            ['findVillage', ['district.truncate']],
            ['findVillage', ['delete']],
            ['findVillage', ['district' => $callback]],
            ['findVillage', ['district' => ['city' => $callback]]],
            ['findVillage', ['district' => [self::class, 'record']]],
            ['findDistrict', 'villages.truncate'],
            ['findDistrict', ['city' => $callback]],
            ['findCity', 'districts.villages.truncate'],
            ['findCity', ['province' => $callback]],
            ['findProvince', 'cities.districts.villages.truncate'],
            ['findProvince', ['cities' => $callback]],
        ];
    }

    #[Test]
    #[DataProvider('unknownRelations')]
    public function unknown_relations_are_refused(string $method, $with): void
    {
        $refused = false;

        try {
            \Indonesia::$method(1, $with);
        } catch (InvalidArgumentException) {
            $refused = true;
        } catch (\Throwable) {
            // Any other error means the name already reached Eloquent.
        }

        $this->assertSame(2, Village::count());
        $this->assertSame(0, self::$calls);
        $this->assertTrue($refused);
    }

    #[Test]
    public function documented_relations_and_nested_arrays_still_work(): void
    {
        $village = \Indonesia::findVillage(1, ['district.city.province']);
        $this->assertSame('ACEH', $village->district->city->province->name);
        $this->assertSame('ACEH', \Indonesia::findVillage(1, 'province')->province->name);
        $this->assertCount(2, \Indonesia::findProvince(1, ['villages'])->villages);
        $this->assertSame('KOTA CONTOH', \Indonesia::findDistrict(1, 'city:code,name')->city->name);
        $this->assertCount(1, \Indonesia::findCity(1, ['districts' => ['villages']])->districts);
        $this->assertSame('KOTA CONTOH', \Indonesia::findCity(1, [])->name);
    }

    #[Test]
    public function relations_added_by_the_application_still_work(): void
    {
        City::resolveRelationUsing('neighbours', fn ($city) => $city->hasMany(City::class, 'province_code', 'province_code'));

        $this->assertCount(1, \Indonesia::findCity(1, ['neighbours'])->neighbours);
    }

    #[Test]
    public function a_request_parameter_cannot_reach_other_methods(): void
    {
        Route::get('/village/{id}', fn (Request $request, $id) => \Indonesia::findVillage($id, $request->input('with')));

        $this->get('/village/1?with=truncate')->assertStatus(500);
        $this->assertSame(2, Village::count());
    }
}
