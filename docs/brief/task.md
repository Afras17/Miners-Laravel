# Take-home brief (MM International — AI-First Full-Stack Developer, Dubai)
Deadline: public GitHub repo link within 3 days of 2026-12-08. Est. 3–4 h.

PART 1 - BUILD (Laravel 11 or newer)
A small app where a logged-in user manages mining machines.
1. Users can register and log in. Add 2FA (TOTP), or explain in the README exactly how you would add it.
2. A user can add a miner (name, IP address, pool URL, worker name) and change the pool URL of his OWN miners only. Validate the pool URL (stratum+tcp:// or stratum+ssl://), rate-limit the endpoint, and write every pool change to an audit log (user, time, old value, new value, IP).
3. Profile picture upload. A PHP file renamed to .jpg must never be able to run. Show in code how you handle it.
4. Feature tests that prove: a user cannot change another user's miner, and a fake image is rejected or neutralised.

PART 2 - CODE REVIEW (about 15 minutes)
List every problem you see in this code and write a fixed version:

    public function updatePool(Request $request, $minerId)
    {
        $miner = Miner::find($minerId);
        $miner->pool_url = $request->pool_url;
        $miner->worker = $request->worker;
        $miner->save();
        return back();
    }

    public function avatar(Request $request)
    {
        $file = $request->file('avatar');
        $file->move(public_path('uploads'), $file->getClientOriginalName());
        return back();
    }

PART 3 - README (half a page)
How would you deploy this app on a fresh Ubuntu server (web server, PHP, SSL, firewall), and how would you set up backups that someone with access to the web server cannot read or delete?

PART 4 - AI WORKFLOW
You may use Claude Code or any other AI tool. In the README, add a short section: which tool you used, one real example where the AI got something wrong, and how you caught it.
