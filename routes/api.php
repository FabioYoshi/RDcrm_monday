<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Http;

Route::post('/webhooks/rd-to-monday', function (Request $request) {

    // 1) O RD envia um array "leads"
    $leads = $request->input('leads', []);

    if (!is_array($leads) || count($leads) === 0) {
        return response()->json([
            'ok' => false,
            'error' => 'Payload sem leads[]',
            'received_keys' => array_keys($request->all()),
        ], 400);
    }

    // 2) Mutation monday (reutilizável)
    $query = <<<'GQL'
mutation ($boardId: ID!, $itemName: String!, $columnValues: JSON!) {
  create_item(board_id: $boardId, item_name: $itemName, column_values: $columnValues) {
    id
  }
}
GQL;

    $created = [];

    foreach ($leads as $lead) {

        // 3) Pega dados do lead na estrutura correta do RD
        $email = isset($lead['email']) ? trim((string) $lead['email']) : '';
        $name  = isset($lead['name']) ? trim((string) $lead['name']) : '';

        // Telefone: no seu payload veio em "mobile_phone"
        $phone = '';
        if (isset($lead['mobile_phone']) && $lead['mobile_phone'] !== null) {
            $phone = trim((string) $lead['mobile_phone']);
        } elseif (isset($lead['personal_phone']) && $lead['personal_phone'] !== null) {
            $phone = trim((string) $lead['personal_phone']);
        } elseif (isset($lead['phone']) && $lead['phone'] !== null) {
            $phone = trim((string) $lead['phone']);
        }

        // Origem: usar conversion_identifier (LP) se existir
        $source = '';
        if (isset($lead['first_conversion']['content']['conversion_identifier'])) {
            $source = trim((string) $lead['first_conversion']['content']['conversion_identifier']);
        } elseif (isset($lead['last_conversion']['content']['conversion_identifier'])) {
            $source = trim((string) $lead['last_conversion']['content']['conversion_identifier']);
        } elseif (isset($lead['source'])) {
            $source = trim((string) $lead['source']);
        }

        // 4) item_name nunca vazio
        $itemName = $name !== '' ? $name : ($email !== '' ? $email : 'Lead sem nome');

        // 5) Column IDs do seu board
        $columnValues = array_filter([
            "text_mkqgwaa1" => $email !== '' ? $email : null,     // e-mail Lead
            "text_mkqgpt1z" => $phone !== '' ? $phone : null,     // Telefone Lead
            "text_mkqgrq17" => $source !== '' ? $source : null,   // Origem do Lead (LP)
            "data" => ["date" => date('Y-m-d')],                  // Data (Lead)
            "text_mkqgem4w" => "Criado via webhook",              // Notas
        ], function ($v) { return $v !== null; });

        $variables = [
            "boardId" => (int) env('MONDAY_BOARD_ID'),
            "itemName" => $itemName,
            "columnValues" => json_encode($columnValues, JSON_UNESCAPED_UNICODE),
        ];

        $response = Http::withHeaders([
            'Authorization' => env('MONDAY_API_TOKEN'),
            'Content-Type' => 'application/json',
        ])->post('https://api.monday.com/v2', [
            'query' => $query,
            'variables' => $variables,
        ]);

        $created[] = [
            "itemName" => $itemName,
            "columnValues" => $columnValues,
            "monday_status" => $response->status(),
            "monday_response" => $response->json(),
        ];
    }

    return response()->json([
        "ok" => true,
        "created" => $created,
    ]);
});
