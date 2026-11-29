<?php

namespace App\Domains\Domains;

/**
 * Consulta de DNS isolada numa classe para os testes trocarem por uma
 * versão falsa.
 */
class DnsLookup
{
    /** @return list<string> textos dos registros TXT */
    public function txt(string $host): array
    {
        return $this->values($host, DNS_TXT, 'txt');
    }

    /** @return list<string> IPs dos registros A */
    public function a(string $host): array
    {
        return $this->values($host, DNS_A, 'ip');
    }

    /** @return list<string> destinos dos registros CNAME */
    public function cname(string $host): array
    {
        return array_map(fn (string $v): string => rtrim(strtolower($v), '.'), $this->values($host, DNS_CNAME, 'target'));
    }

    /** @return list<string> */
    private function values(string $host, int $type, string $field): array
    {
        $records = @dns_get_record($host, $type);

        if (! is_array($records)) {
            return [];
        }

        $values = [];
        foreach ($records as $record) {
            if (isset($record[$field]) && is_string($record[$field])) {
                $values[] = $record[$field];
            }
        }

        return $values;
    }
}
