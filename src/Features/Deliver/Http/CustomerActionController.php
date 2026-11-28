<?php

namespace Tey\Kit\Features\Deliver\Http;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tey\Kit\Features\Deliver\Operations\DeliveryDesk;

/** A customer action on the signed link (Delivery::customerAction()): the link's refusals, the same bare 404, never cached. */
class CustomerActionController
{
    public function store(Request $request, int $delivery, string $token, string $action): Response
    {
        $signed = URL::hasCorrectSignature($request);
        $expired = ! URL::signatureHasNotExpired($request);
        try {
            return app(DeliveryDesk::class)->act($delivery, $token, $action, $request, $signed, $expired);
        } catch (ModelNotFoundException) {
            throw $this->notFound();
        } catch (HttpExceptionInterface $error) {
            throw $error->getStatusCode() === 404 ? $this->notFound() : $error;
        }
    }

    private function notFound(): NotFoundHttpException
    {
        return new NotFoundHttpException('', null, 0, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);
    }
}
