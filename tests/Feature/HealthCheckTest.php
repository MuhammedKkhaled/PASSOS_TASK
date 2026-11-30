<?php

it('responds on the health check endpoint', function (): void {
    $this->get('/up')->assertOk();
});
