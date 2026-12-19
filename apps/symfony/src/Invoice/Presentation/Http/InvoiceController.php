<?php

namespace App\Invoice\Presentation\Http;

use App\Identity\Presentation\Http\StaffContext;
use App\Invoice\Application\GenerateInvoice;
use App\Invoice\Application\GetInvoice;
use App\Invoice\Application\VoidInvoice;
use App\Shared\Domain\Input;
use App\Shared\Infrastructure\SqlState;
use App\Shared\Presentation\ApiError;
use DomainException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

final class InvoiceController
{
    public function __construct(private GetInvoice $query, private GenerateInvoice $generate, private VoidInvoice $void) {}

    public function detail(string $id): JsonResponse
    {
        return $this->respond(fn () => $this->query->execute(Input::number($id)));
    }

    public function generate(Request $request, string $id): JsonResponse
    {
        return $this->respond(function () use ($request, $id) {
            $input = $this->input($request);

            return $this->generate->execute(Input::number($id), $input->actor_id, $input->promotion ?? null);
        }, JsonResponse::HTTP_CREATED);
    }

    public function voidInvoice(Request $request, string $id): JsonResponse
    {
        return $this->respond(function () use ($request, $id) {
            $input = $this->input($request);

            return $this->void->execute(Input::number($id), $input->actor_id, $input->reason ?? null);
        });
    }

    private function input(Request $request): object
    {
        $input = json_decode($request->getContent());
        if (! is_object($input)) {
            throw new InvalidArgumentException('Expected a JSON object.');
        }
        $input->actor_id = Input::number($request->attributes->get(StaffContext::REQUEST_ATTRIBUTE)['id']);

        return $input;
    }

    private function respond(callable $action, int $status = JsonResponse::HTTP_OK): JsonResponse
    {
        try {
            return new JsonResponse($action(), $status);
        } catch (InvalidArgumentException $e) {
            return ApiError::ValidationError->response($e->getMessage());
        } catch (UnexpectedValueException $e) {
            return ApiError::NotFound->response($e->getMessage());
        } catch (DomainException $e) {
            $denied = $e->getCode() === JsonResponse::HTTP_FORBIDDEN;

            return ($denied ? ApiError::Forbidden : ApiError::Conflict)->response($e->getMessage());
        } catch (PDOException $e) {
            if ($e->getCode() !== SqlState::ForeignKeyViolation->value) {
                throw $e;
            }

            return ApiError::ValidationError->response('Invalid reference.');
        }
    }
}
