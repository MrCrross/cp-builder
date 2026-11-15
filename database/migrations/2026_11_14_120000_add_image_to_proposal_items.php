<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Снапшот пути картинки позиции справочника (план §7.3): в редакторе КП
 * у справочных строк показывается превью. Как и name/unit/price, копия
 * фиксируется на момент сохранения — изменение картинки в номенклатуре
 * выпущенные документы не меняет. Только добавление колонки: rebuild
 * таблицы не вызывается, существующие индексы не трогаем.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_items', function (Blueprint $table) {
            $table->string('image')->nullable()->after('unit');
        });
    }

    public function down(): void
    {
        Schema::table('proposal_items', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};
