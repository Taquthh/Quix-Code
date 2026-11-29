<?php

use Illuminate\Database\Eloquent\Model;

/*
 * T1-12: tes arsitektur. Gagal bila ada dd()/dump() tertinggal atau berkas tanpa
 * declare(strict_types=1) di kode aplikasi, factory, dan seeder.
 */

arch('kode aplikasi tidak menyisakan debug')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('kode aplikasi memakai strict_types')
    ->expect('App')
    ->toUseStrictTypes();

arch('factory memakai strict_types')
    ->expect('Database\Factories')
    ->toUseStrictTypes();

arch('seeder memakai strict_types')
    ->expect('Database\Seeders')
    ->toUseStrictTypes();

arch('enum benar-benar enum')
    ->expect('App\Enums')
    ->toBeEnums();

arch('model turunan Eloquent Model')
    ->expect('App\Models')
    ->classes()
    ->toExtend(Model::class)
    ->ignoring('App\Models\Builders');

arch('policy berakhiran Policy')
    ->expect('App\Policies')
    ->classes()
    ->toHaveSuffix('Policy');

arch('trait audit berada di App\Concerns')
    ->expect('App\Concerns\Auditable')
    ->toBeTrait();
