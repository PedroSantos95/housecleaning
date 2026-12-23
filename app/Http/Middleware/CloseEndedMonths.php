<?php

namespace App\Http\Middleware;

use App\Support\CurrentHousehold;
use App\Support\MonthCloser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CloseEndedMonths
{
    public function __construct(private CurrentHousehold $current, private MonthCloser $months) {}

    /**
     * Close the months that ended before anything else happens in the
     * household. So the result is right without a scheduler, and the first
     * change of a new month, such as a new name, does not reach the last one.
     *
     * When closing fails the page still opens. The month takes no changes
     * all the same, and the next request tries again.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $household = $this->current->get();

        if ($household !== null) {
            $this->months->tryToClose($household);
        }

        return $next($request);
    }
}
