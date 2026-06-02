<?php

namespace App\Http\Helpers;

class StatusResponse
{
    // 200
    const OK = ['status' => 'ok', 'code' => 200];
    const DELETED = ['status' => 'deleted', 'code' => 200];
    const CREATED = ['status' => 'created', 'code' => 201];

    // 400
    const INVALID_JSON = ['status' => 'invalid_json', 'code' => 400];
    const BAD_REQUEST = ['status' => 'bad_request', 'code' => 400];
    const WRONG_USER = ['status' => 'wrong_user', 'code' => 400];
    const INVALID = ['status' => 'invalid', 'code' => 401];
}
