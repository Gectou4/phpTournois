<?php
// Petit client HTTP avec cookies, partagé par les tests.
class Client
{
    public $code, $body, $url;
    private $ch;

    public function __construct(private string $base)
    {
        $this->ch = curl_init();
        curl_setopt_array($this->ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 20]);
    }

    public function get(string $query): string { return $this->send($query, null); }
    public function post(string $query, array $data): string { return $this->send($query, $data); }
    public function cookies(): array { return curl_getinfo($this->ch, CURLINFO_COOKIELIST); }

    private function send(string $query, ?array $data): string
    {
        $this->url = $query;
        curl_setopt($this->ch, CURLOPT_URL, $this->base . $query);
        $data === null
            ? curl_setopt($this->ch, CURLOPT_HTTPGET, true)
            : curl_setopt_array($this->ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => array_filter($data, 'is_object') ? $data : http_build_query($data)]);
        $this->body = (string)curl_exec($this->ch);
        $this->code = curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE);
        return $this->body;
    }

    /** Une page complète finit par </html> ou par une redirection JavaScript. */
    public function complete(): bool
    {
        return in_array($this->code, [301, 302], true) || $this->code === 200 && (stripos($this->body, '</html>') !== false || str_contains($this->body, "location.href='") || str_contains($this->body, 'this.close()'));
    }
}
