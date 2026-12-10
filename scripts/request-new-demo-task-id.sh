#!/bin/bash

scripts_dir="$(dirname "$0")"

request_ids_ts_url="https://www.nuke24.net/uri-res/raw/urn:bitprint:LOJ2TC23P4AU7ZMXO5BJP44FLPPPIAVU.5T7R6GCBZRYIYPS6IBWTHQFZ6M72UIC6LPDMZQI/request-ids.ts"

deno run --unsafely-ignore-certificate-errors=oid-allocator.nuke24.net --allow-net \
     --ext=ts "$request_ids_ts_url" \
     https://oid-allocator.nuke24.net/api/spaces/1/3/6/1/4/1/44868/261/46/15009/allocations --allocate/tasks=1 \
     -o -
