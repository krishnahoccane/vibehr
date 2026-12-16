<?php

namespace App\Http\Controllers;

use App\Models\FormEntry;
use App\Models\HrmsForm;
use App\Services\FormWorkflowEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncomingWebhookController extends Controller
{
    /**
     * Functionality 1: Create a new Form Entry via external HTTP POST Webhook and start its workflow.
     * Supports JSON (application/json), form-urlencoded, and multipart/form-data.
     * Supports REST API routing + v1/v2 versioned URLs.
     */
    public function createEntry(Request $request, HrmsForm $form, string $webhookId): JsonResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        if ($form->status !== 'active') {
            return response()->json(['ok' => false, 'error' => 'Form is inactive.'], 404);
        }

        $webhookConfig = null;
        foreach ($form->incomingWebhooks() as $wh) {
            if (is_array($wh) && (string) ($wh['id'] ?? '') === $webhookId) {
                $webhookConfig = $wh;
                break;
            }
        }

        if (! $webhookConfig || empty($webhookConfig['is_active'])) {
            return response()->json(['ok' => false, 'error' => 'Incoming webhook endpoint not found or disabled.'], 404);
        }

        $authCheck = $this->authenticateRequest(
            $request,
            (string) ($webhookConfig['api_key'] ?? ''),
            (string) ($webhookConfig['api_secret'] ?? ''),
            ! empty($webhookConfig['require_https'])
        );

        if (! $authCheck['ok']) {
            return response()->json(['ok' => false, 'error' => $authCheck['error']], $authCheck['status']);
        }

        $payload = $this->extractPayload($request);
        $format = $this->detectFormat($request);

        $result = FormWorkflowEngine::createEntryFromIncomingWebhook($form, $webhookConfig, $payload, $format);

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $result['message'] ?? 'Validation failed.',
                'errors' => $result['errors'] ?? [],
            ], (int) ($result['status'] ?? 422));
        }

        /** @var FormEntry $entry */
        $entry = $result['entry'];

        return response()->json([
            'ok' => true,
            'entry_id' => $entry->id,
            'entry_code' => $entry->entry_code,
            'form_slug' => $form->slug,
            'workflow_status' => $entry->workflow_status,
            'current_step_id' => $entry->current_step_id,
            'current_step_name' => $entry->current_step_name,
            'mapped_fields' => $result['mapped_fields'] ?? [],
        ], 201);
    }

    /**
     * Functionality 2: Resume an existing workflow paused at an Incoming Webhook step and update fields.
     */
    public function resumeStep(Request $request, string $entryCode, string $stepId): JsonResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $entry = FormEntry::with('form')
            ->where('entry_code', strtoupper(trim($entryCode)))
            ->first();

        if (! $entry || ! $entry->form) {
            return response()->json(['ok' => false, 'error' => 'Workflow entry not found.'], 404);
        }

        $step = $entry->currentStepConfig();
        if (
            ! $step
            || ($step['type'] ?? '') !== 'incoming_webhook'
            || (string) ($step['id'] ?? '') !== $stepId
            || $entry->workflow_status !== 'waiting_webhook'
        ) {
            return response()->json([
                'ok' => false,
                'error' => 'Entry is not currently paused at the specified Incoming Webhook step.',
            ], 409);
        }

        $authCheck = $this->authenticateRequest(
            $request,
            (string) ($step['api_key'] ?? ''),
            (string) ($step['api_secret'] ?? ''),
            ! empty($step['require_https'])
        );

        if (! $authCheck['ok']) {
            return response()->json(['ok' => false, 'error' => $authCheck['error']], $authCheck['status']);
        }

        $payload = $this->extractPayload($request);
        $format = $this->detectFormat($request);

        $result = FormWorkflowEngine::resumeIncomingWebhook($entry, $payload, $format, null);

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'error' => $result['message'] ?? 'Unable to resume workflow.',
                'errors' => $result['errors'] ?? [],
            ], (int) ($result['status'] ?? 422));
        }

        /** @var FormEntry $updated */
        $updated = $result['entry'];

        return response()->json([
            'ok' => true,
            'entry_id' => $updated->id,
            'entry_code' => $updated->entry_code,
            'workflow_status' => $updated->workflow_status,
            'current_step_id' => $updated->current_step_id,
            'current_step_name' => $updated->current_step_name,
            'updated_fields' => $result['updated_fields'] ?? [],
        ], 200);
    }

    /**
     * Authenticates incoming webhook calls using constant-time API Key & API Secret verification,
     * supporting X-Webhook-Key/X-Webhook-Secret headers, HTTP Basic Auth, or Authorization Bearer <key>:<secret>,
     * plus optional HMAC-SHA256 signature verification (X-Webhook-Signature) and HTTPS enforcement.
     *
     * @return array{ok: bool, status: int, error?: string}
     */
    private function authenticateRequest(
        Request $request,
        string $expectedKey,
        string $expectedSecret,
        bool $requireHttps
    ): array {
        if ($requireHttps && ! $request->isSecure()) {
            return ['ok' => false, 'status' => 403, 'error' => 'HTTPS is required for this incoming webhook endpoint.'];
        }

        if ($expectedKey === '' || $expectedSecret === '') {
            return ['ok' => false, 'status' => 503, 'error' => 'Webhook API Key and Secret are not configured on this endpoint.'];
        }

        // 1. Check custom headers first
        $providedKey = (string) $request->header('X-Webhook-Key', '');
        $providedSecret = (string) $request->header('X-Webhook-Secret', '');

        // 2. Fallback to HTTP Basic Auth (username = api_key, password = api_secret)
        if ($providedKey === '' && $providedSecret === '' && $request->getUser() !== null) {
            $providedKey = (string) $request->getUser();
            $providedSecret = (string) ($request->getPassword() ?? '');
        }

        // 3. Fallback to Authorization: Bearer <api_key>:<api_secret>
        if ($providedKey === '' && $providedSecret === '') {
            $bearer = (string) ($request->bearerToken() ?? '');
            if (str_contains($bearer, ':')) {
                [$providedKey, $providedSecret] = explode(':', $bearer, 2);
            }
        }

        // 4. Optional HMAC-SHA256 signature verification if X-Webhook-Signature is supplied with X-Webhook-Key
        $signatureHeader = (string) $request->header('X-Webhook-Signature', '');
        if ($signatureHeader !== '' && $providedKey !== '') {
            $computed = hash_hmac('sha256', (string) $request->getContent(), $expectedSecret);
            $cleanSig = preg_replace('/^sha256=/i', '', trim($signatureHeader)) ?? '';
            if (hash_equals($expectedKey, $providedKey) && hash_equals($computed, $cleanSig)) {
                return ['ok' => true, 'status' => 200];
            }

            return ['ok' => false, 'status' => 401, 'error' => 'Invalid webhook HMAC signature or API key.'];
        }

        if (! hash_equals($expectedKey, $providedKey) || ! hash_equals($expectedSecret, $providedSecret)) {
            return ['ok' => false, 'status' => 401, 'error' => 'Invalid webhook API key or API secret.'];
        }

        return ['ok' => true, 'status' => 200];
    }

    /**
     * Extracts incoming data transparently across application/json, application/x-www-form-urlencoded, and multipart/form-data.
     */
    private function extractPayload(Request $request): array
    {
        if ($request->isJson()) {
            $decoded = json_decode((string) $request->getContent(), true);
            return is_array($decoded) ? $decoded : [];
        }

        return $request->post() ?: $request->all();
    }

    private function detectFormat(Request $request): string
    {
        $ct = strtolower((string) $request->header('Content-Type', ''));
        if (str_contains($ct, 'application/json')) {
            return 'application/json';
        }
        if (str_contains($ct, 'multipart/form-data')) {
            return 'multipart/form-data';
        }

        return 'application/x-www-form-urlencoded';
    }
}
