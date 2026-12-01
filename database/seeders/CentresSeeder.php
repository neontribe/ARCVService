<?php

namespace Database\Seeders;

use App\Centre;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CentresSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // fix sponsor 1.
        factory(Centre::class)->create(["sponsor_id" => 1]);

        //random centres
        $centres = factory(Centre::class, 3)->create();

        // Grab one and change print pref to individual and another to collection.
        $centres[0]->print_pref = 'collection';
        $centres[0]->save();
        $centres[1]->print_pref = 'individual';
        $centres[1]->save();

        // 3 centres attached to sponsors with IDs to mirror live data
        factory(Centre::class)->create(["sponsor_id" => 3]);
        factory(Centre::class)->create(["sponsor_id" => 4]);
        factory(Centre::class)->create(["sponsor_id" => 6]);

        // Scottish centre
        factory(Centre::class)->create(["sponsor_id" => 8]);

        // Social prescribing centre
        factory(Centre::class)->create(['name' => 'Prescribing Centre', 'sponsor_id' => 9]);

        // Tower Hamlet SP centre
        factory(Centre::class)->create(['name' => 'Tower Hamlet SP', 'sponsor_id' => 10]);

        // Lambeth SP centre
        factory(Centre::class)->create(['name' => 'Lambeth SP', 'sponsor_id' => 11]);

        // Collecting centre for collection testing - sponsor 12
        factory(Centre::class)->create(['name' => 'Collecting Centre', 'sponsor_id' => 12, 'can_collect' => 1]);

        // Admin centre - created last so other seeded ids are unaffected, then moved to the admin id,
        // because MySQL turns an inserted id of 0 into the next auto-increment value.
        $admin = factory(Centre::class)->create(['name' => 'ARC Admin', 'sponsor_id' => 1]);
        DB::table('centres')
            ->where('id', $admin->id)
            ->update(['id' => (int) config('arc.admin_centre_id')]);

        // Give back the id we borrowed, so centres seeded later keep their expected ids.
        match (DB::getDriverName()) {
            'mysql' => DB::statement('ALTER TABLE centres AUTO_INCREMENT = 1'),
            'sqlite' => DB::statement(
                "UPDATE sqlite_sequence SET seq = (SELECT MAX(id) FROM centres) WHERE name = 'centres'"
            ),
            default => null,
        };
    }
}
