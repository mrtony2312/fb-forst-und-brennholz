<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shop_settings')) {
            $row = DB::table('shop_settings')->where('key', 'payment_account')->first();
            if ($row !== null) {
                $value = json_decode((string) $row->value, true);
                if (is_array($value)) {
                    $address = (string) ($value['address'] ?? '');
                    if ($address === '' || preg_match('/Lenzburg|\b5600\b/i', $address) === 1) {
                        $value['address'] = 'Haarziegelhütte 10a, 92366 Hohenfels, Deutschland';
                        DB::table('shop_settings')->where('key', 'payment_account')->update([
                            'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }

        if (! Schema::hasTable('products')) {
            return;
        }

        $lead = '<p>Lieferung in Deutschland nach Terminabsprache. Die Frist von 2 bis 5 Werktagen gilt für diesen Artikel nicht. Den Liefertermin bestätigen wir in der Auftragsbestätigung.</p>';

        DB::table('products')
            ->where('name', 'like', '%LKW-Ladung%')
            ->update([
                'description' => '<p>LKW-Ladung Brennholz für Großabnehmer. Dieses Angebot ist keine Paketlieferung an Endkunden.</p>'.$lead.'<p>Kammergetrocknetes Buchenbrennholz, ofenfertig, Restfeuchte im Holzkern unter 20 %. Scheitlängen 25, 33 oder 50 cm. Eine Ladung umfasst ca. 54 Raummeter.</p>',
                'short_description' => '<p>Großabnehmer. Lieferung nach Terminabsprache, nicht in 2 bis 5 Werktagen.</p>',
                'updated_at' => now(),
            ]);

        DB::table('products')
            ->where('name', 'like', '%Brennholz-LKW%')
            ->update([
                'description' => '<p>Halber Brennholz-LKW für Großabnehmer. Dieses Angebot ist keine Paketlieferung an Endkunden.</p>'.$lead.'<p>Kammergetrocknetes Buchenbrennholz, ofenfertig, Restfeuchte im Holzkern unter 20 %. Die genaue Menge steht in der Auftragsbestätigung.</p>',
                'short_description' => '<p>Halbe LKW-Ladung für Großabnehmer. Lieferung nach Terminabsprache.</p>',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // The previous Swiss payment address and the old truck copy are not restored.
    }
};
