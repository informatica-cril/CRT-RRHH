<?php

namespace App\Support;

use App\Models\Department;

/** Filtre i etiqueta de departament per als registres d'auditoria (a través de la persona). */
class FiltreDepartament
{
    public static function aplica($query, $departamentId)
    {
        return $query->whereHas('user', fn ($u) => $u->whereHas('departments', fn ($d) => $d->where('departments.id', (int) $departamentId)));
    }

    /** Opcions del desplegable. */
    public static function opcions()
    {
        return Department::query()->orderBy('sort')->orderBy('name')->get(['id', 'name']);
    }

    /** Departaments d'una persona, per a la columna del CSV. */
    public static function text($user): string
    {
        return $user ? $user->departments->sortBy('sort')->pluck('name')->implode(', ') : '';
    }
}
