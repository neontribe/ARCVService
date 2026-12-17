<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;

/**
 * Moves oauth_clients to the Passport 13 schema.
 * See vendor/laravel/passport/UPGRADE.md, "OAuth Client Table Changes".
 * Strongly recommended with integer client IDs (laravel/passport#1912).
 */
return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('oauth_clients', static function (Blueprint $table) {
            $table->nullableMorphs('owner', after: 'user_id');

            $table->after('provider', static function (Blueprint $table) {
                $table->text('redirect_uris')->nullable();
                $table->text('grant_types')->nullable();
            });
        });

        // The Client accessors derive redirect_uris and grant_types from the old columns.
        foreach (Passport::client()->cursor() as $client) {
            Model::withoutTimestamps(static fn () => $client->forceFill([
                'owner_id' => $client->user_id,
                'owner_type' => $client->user_id
                    ? config('auth.providers.' . ($client->provider ?: config('auth.guards.api.provider')) . '.model')
                    : null,
                'redirect_uris' => $client->redirect_uris,
                'grant_types' => $client->grant_types,
            ])->save());
        }

        Schema::table('oauth_clients', static function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });

        Schema::table('oauth_clients', static function (Blueprint $table) {
            $table->dropColumn(['user_id', 'redirect', 'personal_access_client', 'password_client']);

            $table->text('redirect_uris')->nullable(false)->change();
            $table->text('grant_types')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('oauth_clients', static function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->index()->after('id');
            $table->text('redirect')->nullable()->after('provider');
            $table->boolean('personal_access_client')->default(false)->after('redirect');
            $table->boolean('password_client')->default(false)->after('personal_access_client');
        });

        foreach (DB::table('oauth_clients')->get() as $client) {
            $grantTypes = json_decode($client->grant_types ?? '[]', true) ?: [];
            $redirectUris = json_decode($client->redirect_uris ?? '[]', true) ?: [];

            DB::table('oauth_clients')->where('id', $client->id)->update([
                'user_id' => $client->owner_id,
                'redirect' => implode(',', $redirectUris),
                'personal_access_client' => in_array('personal_access', $grantTypes, true),
                'password_client' => in_array('password', $grantTypes, true),
            ]);
        }

        Schema::table('oauth_clients', static function (Blueprint $table) {
            $table->text('redirect')->nullable(false)->change();
            $table->dropMorphs('owner');
            $table->dropColumn(['redirect_uris', 'grant_types']);
        });
    }
};
