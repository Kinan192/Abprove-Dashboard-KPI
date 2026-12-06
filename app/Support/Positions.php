<?php

namespace App\Support;

/** Staff positions (Jabatan) are fixed: Ketua Unit and Pelaksana. They cannot be added, renamed or deleted. */
final class Positions
{
    public const FIXED = ['KETUA-UNIT' => 'Ketua Unit', 'PELAKSANA' => 'Pelaksana'];

    public const LOCKED_MESSAGE = 'Jabatan tetap: Ketua Unit dan Pelaksana. Jabatan tidak dapat ditambah, diubah atau dihapus.';
}
