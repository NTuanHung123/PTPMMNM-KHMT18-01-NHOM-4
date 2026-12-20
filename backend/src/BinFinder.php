<?php
/** Tìm thùng rác theo loại. Khoảng cách tạm tính đường chim bay trên sơ đồ, sau này thay bằng đồ thị đường đi. */
class BinFinder
{
    /** Nhóm AI -> loại thùng. khong_xac_dinh không có thùng, người dùng chọn tay. */
    public const GROUP_TO_BIN = ['tai_che' => 'tai_che', 'khong_tai_che' => 'con_lai'];
    public const BIN_VI = [
        'tai_che'  => 'Thùng tái chế',
        'huu_co'   => 'Thùng hữu cơ',
        'nguy_hai' => 'Thùng nguy hại/y tế',
        'con_lai'  => 'Thùng rác còn lại',
    ];

    private array $zones = [];

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true);
        foreach ($data['zones'] ?? [] as $z) {
            $this->zones[$z['id']] = $z;
        }
    }

    public function zones(): array
    {
        return array_values($this->zones);
    }

    public function zone(string $id): ?array
    {
        return $this->zones[$id] ?? null;
    }

    public function binTypeFor(string $group): ?string
    {
        return self::GROUP_TO_BIN[$group] ?? null;
    }

    /** Thùng gần nhất loại $type tính từ khu $zoneId, hoặc null nếu không khu nào có. */
    public function nearest(string $zoneId, string $type): ?array
    {
        $from = $this->zone($zoneId);
        if ($from === null) {
            return null;
        }
        $best = null;
        foreach ($this->zones as $z) {
            if (!in_array($type, $z['types'], true)) {
                continue;
            }
            $d = hypot($z['x'] - $from['x'], $z['y'] - $from['y']);
            if ($best === null || $d < $best['distance']) {
                $best = [
                    'type'      => $type,
                    'type_name' => self::BIN_VI[$type] ?? $type,
                    'bin'       => $z['bin'],
                    'zone'      => $z['id'],
                    'place'     => $z['name'],
                    'same_zone' => $z['id'] === $zoneId,
                    'distance'  => (int) round($d),
                ];
            }
        }
        return $best;
    }
}
