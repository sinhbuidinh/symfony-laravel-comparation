<?php

namespace App\Inventory\Presentation\Http;

use App\Shared\Infrastructure\SqlState;
use App\Shared\Presentation\ApiError;
use DomainException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

trait InventoryHttp
{
    private function input(Request $request): object
    {
        $input = json_decode($request->getContent());
        if (! is_object($input)) {
            throw new InvalidArgumentException('Expected a JSON object.');
        }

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
            if ($e->getCode() === SqlState::UniqueViolation->value) {
                return ApiError::Conflict->response('Duplicate SKU.');
            }
            if ($e->getCode() === SqlState::NumericOverflow->value) {
                return ApiError::ValidationError->response('Quantity out of range.');
            }
            if ($e->getCode() !== SqlState::ForeignKeyViolation->value) {
                throw $e;
            }

            return ApiError::ValidationError->response('Invalid reference.');
        }
    }
}
