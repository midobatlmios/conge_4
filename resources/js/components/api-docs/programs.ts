/** The same program twice: reads every page of a list. The key comes from the environment, never from the code. */
export const programs = (url: string) => [
    {
        label: 'PHP',
        code: String.raw`<?php

$key = getenv('API_KEY');
$url = '${url}';
$employees = [];

while ($url !== null) {
    $call = curl_init($url);
    curl_setopt_array($call, [
        CURLOPT_HTTPHEADER => ["Authorization: Bearer {$key}"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ]);
    $body = curl_exec($call);
    $status = curl_getinfo($call, CURLINFO_RESPONSE_CODE);

    if ($status !== 200) {
        throw new RuntimeException("Erreur {$status} : " . ($body ?: curl_error($call)));
    }

    $page = json_decode($body, true);
    $employees = array_merge($employees, $page['data']);
    $url = $page['next'];
}

echo count($employees), " employés\n";`,
    },
    {
        label: 'Python',
        code: String.raw`import os

import requests

headers = {"Authorization": f"Bearer {os.environ['API_KEY']}"}
url = "${url}"
employees = []

while url:
    response = requests.get(url, headers=headers, timeout=30)
    if response.status_code != 200:
        raise RuntimeError(f"Erreur {response.status_code} : {response.text}")

    page = response.json()
    employees += page["data"]
    url = page["next"]

print(len(employees), "employés")`,
    },
];
