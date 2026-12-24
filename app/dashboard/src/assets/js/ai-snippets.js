/**
 * The code a website adds to its server to report AI robots (AiTrafficPage),
 * for each technology. `steps` returns what to do, in order: a title, a detail
 * (HTML) and a code block with the name of its file.
 */
const AiSnippets = {
  /** User agents worth reporting. Petitstats then tells which robot it is, and ignores the others. */
  ROBOTS: "gpt|oai-|claude|anthropic|google-?agent|gemini|notebooklm|perplexity|mistral|meta-|duckassist|grok|kimi|deepseek|qwen|amzn|amazonbot|applebot|bytespider|ccbot|cohere|manus|phind|youbot|exabot|exasearch|linkup|tavily|shap",

  list() {
    return [
      { id: "next", name: "Next.js", icon: "nextdotjs", steps: (setup) => this.next(setup) },
      { id: "nuxt", name: "Nuxt", icon: "nuxt", steps: (setup) => this.nuxt(setup) },
      { id: "sveltekit", name: "SvelteKit", icon: "svelte", steps: (setup) => this.svelteKit(setup) },
      { id: "astro", name: "Astro", icon: "astro", steps: (setup) => this.astro(setup) },
      { id: "express", name: "Express", icon: "express", steps: (setup) => this.express(setup) },
      { id: "wordpress", name: "WordPress", icon: "wordpress", steps: (setup) => this.wordpress(setup) },
      { id: "laravel", name: "Laravel", icon: "laravel", steps: (setup) => this.laravel(setup) },
      { id: "php", name: "PHP", icon: "php", steps: (setup) => this.php(setup) },
      { id: "django", name: "Django", icon: "django", steps: (setup) => this.django(setup) },
      { id: "flask", name: "Flask", icon: "flask", steps: (setup) => this.flask(setup) },
      { id: "fastapi", name: "FastAPI", icon: "fastapi", steps: (setup) => this.fastapi(setup) },
      { id: "rails", name: "Rails", icon: "rubyonrails", steps: (setup) => this.rails(setup) },
      { id: "cloudflare", name: "Cloudflare", icon: "cloudflare", steps: (setup) => this.cloudflare(setup) },
    ];
  },

  // ── JavaScript ─────────────────────────────────────────────────────────────

  /** For the frameworks that hand over a standard Request. */
  requestHelper({ endpoint, site_id, key }, typed = true) {
    const type = (name) => typed ? `: ${name}` : "";
    return `const AI_ROBOTS = /${this.ROBOTS}/i;

/** Tells Petitstats when an AI robot reads a page. */
export async function reportAiRead(request${type("Request")}, address = "") {
  const { headers, method, url } = request;
  const userAgent = headers.get("user-agent") ?? "";
  const path = new URL(url).pathname;
  if (method !== "GET" || path.startsWith("/api/") || !AI_ROBOTS.test(userAgent)) return;

  const ip =
    headers.get("cf-connecting-ip") ??
    headers.get("x-real-ip") ??
    headers.get("x-forwarded-for")?.split(",").pop()?.trim() ??
    address;

  await fetch("${endpoint}", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      site_id: "${site_id}",
      key: "${key}",
      path,
      user_agent: userAgent,
      ip,
    }),
    signal: AbortSignal.timeout(5000),
  }).catch(() => {});
}`;
  },

  next(setup) {
    return [
      { title: "Create this file", file: "lib/petitstats.ts", code: this.requestHelper(setup) },
      {
        title: "Call it from your proxy",
        detail: "Already have a <code>proxy.ts</code>? Add the <code>event.waitUntil</code> line to it, and check that its <code>matcher</code> covers all your pages. Before Next.js 16, the file is <code>middleware.ts</code> and the function <code>middleware</code>.",
        file: "proxy.ts",
        code: `import { NextResponse } from "next/server";
import type { NextFetchEvent, NextRequest } from "next/server";
import { reportAiRead } from "./lib/petitstats";

export function proxy(request: NextRequest, event: NextFetchEvent) {
  event.waitUntil(reportAiRead(request));
  return NextResponse.next();
}

export const config = {
  // Every page, without the API, the assets and the files.
  matcher: "/((?!api/|_next/|.*\\\\..*).*)",
};`,
      },
    ];
  },

  nuxt({ endpoint, site_id, key }) {
    return [{
      title: "Create this file",
      detail: "Nuxt loads it by itself. Your website has to run on a server, not be generated as static files.",
      file: "server/middleware/petitstats.ts",
      code: `const AI_ROBOTS = /${this.ROBOTS}/i;

/** Tells Petitstats when an AI robot reads a page. */
export default defineEventHandler((event) => {
  const userAgent = getHeader(event, "user-agent") ?? "";
  if (event.method !== "GET" || event.path.startsWith("/api/") || !AI_ROBOTS.test(userAgent)) return;

  const ip =
    getHeader(event, "cf-connecting-ip") ??
    getHeader(event, "x-real-ip") ??
    getHeader(event, "x-forwarded-for")?.split(",").pop()?.trim() ??
    getRequestIP(event) ??
    "";

  event.waitUntil(
    fetch("${endpoint}", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        site_id: "${site_id}",
        key: "${key}",
        path: event.path,
        user_agent: userAgent,
        ip,
      }),
      signal: AbortSignal.timeout(5000),
    }).catch(() => {}),
  );
});`,
    }];
  },

  svelteKit(setup) {
    return [
      { title: "Create this file", file: "src/lib/server/petitstats.ts", code: this.requestHelper(setup) },
      {
        title: "Call it from your hooks",
        detail: "Already have a <code>handle</code>? Add the <code>if</code> line to it. Prerendered pages do not go through it.",
        file: "src/hooks.server.ts",
        code: `import { building } from "$app/environment";
import type { Handle } from "@sveltejs/kit";
import { reportAiRead } from "$lib/server/petitstats";

export const handle: Handle = ({ event, resolve }) => {
  if (!building) void reportAiRead(event.request, event.getClientAddress());
  return resolve(event);
};`,
      },
    ];
  },

  astro(setup) {
    return [
      { title: "Create this file", file: "src/lib/petitstats.ts", code: this.requestHelper(setup) },
      {
        title: "Call it from your middleware",
        detail: "Only pages rendered on demand go through it. That takes an adapter, such as Node, and <code>output: \"server\"</code> in <code>astro.config.mjs</code>. For a static website, choose Cloudflare.",
        file: "src/middleware.ts",
        code: `import { defineMiddleware } from "astro:middleware";
import { reportAiRead } from "./lib/petitstats";

export const onRequest = defineMiddleware((context, next) => {
  if (!context.isPrerendered) void reportAiRead(context.request, context.clientAddress);
  return next();
});`,
      },
    ];
  },

  express({ endpoint, site_id, key }) {
    return [{
      title: "Paste this before your routes",
      detail: "Right after <code>const app = express()</code>. It needs Node.js 18 or later.",
      file: "JavaScript",
      code: `const AI_ROBOTS = /${this.ROBOTS}/i;

// Tells Petitstats when an AI robot reads a page.
app.use((req, res, next) => {
  const userAgent = req.get("user-agent") ?? "";
  if (req.method === "GET" && !req.path.startsWith("/api/") && AI_ROBOTS.test(userAgent)) {
    fetch("${endpoint}", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        site_id: "${site_id}",
        key: "${key}",
        path: req.path,
        user_agent: userAgent,
        ip:
          req.get("cf-connecting-ip") ??
          req.get("x-real-ip") ??
          req.get("x-forwarded-for")?.split(",").pop().trim() ??
          req.socket.remoteAddress,
      }),
      signal: AbortSignal.timeout(5000),
    }).catch(() => {});
  }
  next();
});`,
    }];
  },

  cloudflare(setup) {
    return [
      {
        title: "Create a Worker with this code",
        detail: "It suits any website whose domain goes through Cloudflare, even a static one. In Cloudflare, open Workers, create one and replace its code.",
        file: "worker.js",
        code: `${this.requestHelper(setup, false)}

export default {
  async fetch(request, env, ctx) {
    // If this code ever fails, the website still answers.
    ctx.passThroughOnException();
    ctx.waitUntil(reportAiRead(request));
    return fetch(request);
  },
};`,
      },
      {
        title: "Run it on your website",
        detail: "In the settings of the Worker, add a route for your domain, such as <code>example.com/*</code>. Every request of the website then counts towards the limits of your Cloudflare plan.",
      },
    ];
  },

  // ── PHP ────────────────────────────────────────────────────────────────────

  wordpress({ endpoint, site_id, key }) {
    return [{
      title: "Create this file",
      detail: "Create the <code>mu-plugins</code> folder if it does not exist. WordPress loads the file by itself, there is nothing to activate. If a plugin keeps your pages in a cache, the pages it serves may not be counted.",
      file: "wp-content/mu-plugins/petitstats.php",
      code: `<?php
/* Plugin Name: Petitstats AI traffic */

// Tells Petitstats when an AI robot reads a page.
add_action('template_redirect', function () {
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || is_feed() || is_robots()
        || !preg_match('/${this.ROBOTS}/i', $user_agent)) {
        return;
    }
    add_action('shutdown', function () use ($user_agent) {
        // The page is sent first, so it is never slowed down.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        wp_remote_post('${endpoint}', [
            'timeout' => 5,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode([
                'site_id' => '${site_id}',
                'key' => '${key}',
                'path' => $_SERVER['REQUEST_URI'] ?? '/',
                'user_agent' => $user_agent,
                'ip' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '',
            ]),
        ]);
    }, 100);
});`,
    }];
  },

  laravel({ endpoint, site_id, key }) {
    return [
      {
        title: "Create this file",
        file: "app/Http/Middleware/ReportAiReads.php",
        code: `<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Http;
use Symfony\\Component\\HttpFoundation\\Response;
use Throwable;

/** Tells Petitstats when an AI robot reads a page. */
class ReportAiReads
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** Runs once the page is sent, so it is never slowed down. */
    public function terminate(Request $request, Response $response): void
    {
        if (! $request->isMethod('GET') || ! preg_match('/${this.ROBOTS}/i', (string) $request->userAgent())) {
            return;
        }
        try {
            Http::timeout(5)->post('${endpoint}', [
                'site_id' => '${site_id}',
                'key' => '${key}',
                'path' => $request->getPathInfo(),
                'user_agent' => $request->userAgent(),
                'ip' => $request->header('CF-Connecting-IP') ?? $request->header('X-Real-IP') ?? $request->ip(),
            ]);
        } catch (Throwable) {
            // Statistics must never break the website.
        }
    }
}`,
      },
      {
        title: "Add it to your pages",
        detail: "Put the <code>append</code> line in the <code>withMiddleware</code> you already have. Before Laravel 11, add the class to the <code>web</code> group of <code>app/Http/Kernel.php</code> instead.",
        file: "bootstrap/app.php",
        code: `->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [\\App\\Http\\Middleware\\ReportAiReads::class]);
})`,
      },
    ];
  },

  php({ endpoint, site_id, key }) {
    return [{
      title: "Paste this at the very top of your pages",
      detail: "Put it in the file all your pages load first, such as <code>index.php</code> or your header.",
      file: "PHP",
      code: `<?php
// Tells Petitstats when an AI robot reads a page.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && preg_match('/${this.ROBOTS}/i', $_SERVER['HTTP_USER_AGENT'] ?? '')) {
    register_shutdown_function(function () {
        // The page is sent first, so it is never slowed down.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        @file_get_contents('${endpoint}', false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/json',
            'timeout' => 5,
            'content' => json_encode([
                'site_id' => '${site_id}',
                'key' => '${key}',
                'path' => $_SERVER['REQUEST_URI'] ?? '/',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
                'ip' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '',
            ]),
        ]]));
    });
}
?>`,
    }];
  },

  // ── Python ─────────────────────────────────────────────────────────────────

  pythonHelper({ endpoint, site_id, key }) {
    return `import json
import re
import threading
import urllib.request

AI_ROBOTS = re.compile(r"${this.ROBOTS}", re.I)


def report_ai_read(method, path, headers, address):
    """Tells Petitstats when an AI robot reads a page, without slowing it down."""
    user_agent = headers.get("User-Agent") or ""
    if method != "GET" or path.startswith("/api/") or not AI_ROBOTS.search(user_agent):
        return
    ip = (
        headers.get("CF-Connecting-IP")
        or headers.get("X-Real-IP")
        or (headers.get("X-Forwarded-For") or "").split(",")[-1].strip()
        or address
        or ""
    )
    body = {
        "site_id": "${site_id}",
        "key": "${key}",
        "path": path,
        "user_agent": user_agent,
        "ip": ip,
    }
    threading.Thread(target=_send, args=(body,), daemon=True).start()


def _send(body):
    request = urllib.request.Request(
        "${endpoint}",
        json.dumps(body).encode(),
        {"Content-Type": "application/json"},
    )
    try:
        urllib.request.urlopen(request, timeout=5).close()
    except OSError:
        pass`;
  },

  django(setup) {
    return [
      {
        title: "Create this file",
        detail: "Next to your <code>settings.py</code>.",
        file: "petitstats.py",
        code: `${this.pythonHelper(setup)}


class AiReadsMiddleware:
    def __init__(self, get_response):
        self.get_response = get_response

    def __call__(self, request):
        report_ai_read(request.method, request.path, request.headers, request.META.get("REMOTE_ADDR"))
        return self.get_response(request)`,
      },
      {
        title: "Add it to your settings",
        detail: "Put the line first in <code>MIDDLEWARE</code>, and replace <code>myproject</code> with the name of the folder.",
        file: "settings.py",
        code: `MIDDLEWARE = [
    "myproject.petitstats.AiReadsMiddleware",
    # ...the ones you already have
]`,
      },
    ];
  },

  flask(setup) {
    return [
      { title: "Create this file", detail: "Next to your application.", file: "petitstats.py", code: this.pythonHelper(setup) },
      {
        title: "Call it from your application",
        detail: "Right after <code>app = Flask(__name__)</code>.",
        file: "app.py",
        code: `from flask import request
from petitstats import report_ai_read


@app.before_request
def report_ai_robots():
    report_ai_read(request.method, request.path, request.headers, request.remote_addr)`,
      },
    ];
  },

  fastapi(setup) {
    return [
      { title: "Create this file", detail: "Next to your application.", file: "petitstats.py", code: this.pythonHelper(setup) },
      {
        title: "Call it from your application",
        detail: "Right after <code>app = FastAPI()</code>.",
        file: "main.py",
        code: `from fastapi import Request
from petitstats import report_ai_read


@app.middleware("http")
async def report_ai_robots(request: Request, call_next):
    address = request.client.host if request.client else ""
    report_ai_read(request.method, request.url.path, request.headers, address)
    return await call_next(request)`,
      },
    ];
  },

  // ── Ruby ───────────────────────────────────────────────────────────────────

  rails({ endpoint, site_id, key }) {
    return [{
      title: "Create this file, then restart Rails",
      file: "config/initializers/petitstats.rb",
      code: `require "json"
require "net/http"

# Tells Petitstats when an AI robot reads a page.
class PetitstatsAiReads
  AI_ROBOTS = /${this.ROBOTS}/i
  ENDPOINT = URI("${endpoint}")

  def initialize(app)
    @app = app
  end

  def call(env)
    path = env["PATH_INFO"].to_s
    if env["REQUEST_METHOD"] == "GET" && !path.start_with?("/api/") && AI_ROBOTS.match?(env["HTTP_USER_AGENT"].to_s)
      report(path, env)
    end
    @app.call(env)
  end

  private

  def report(path, env)
    body = {
      site_id: "${site_id}",
      key: "${key}",
      path: path,
      user_agent: env["HTTP_USER_AGENT"],
      ip: env["HTTP_CF_CONNECTING_IP"] || env["HTTP_X_REAL_IP"] ||
        env["HTTP_X_FORWARDED_FOR"]&.split(",")&.last&.strip || env["REMOTE_ADDR"]
    }.to_json
    # In the background, so the page never waits for it.
    Thread.new do
      Net::HTTP.start(ENDPOINT.host, ENDPOINT.port, use_ssl: ENDPOINT.scheme == "https", open_timeout: 5, read_timeout: 5) do |http|
        http.post(ENDPOINT.path, body, "Content-Type" => "application/json")
      end
    rescue StandardError
      nil
    end
  end
end

Rails.application.config.middleware.use PetitstatsAiReads`,
    }];
  },

  // ── Any other website ──────────────────────────────────────────────────────

  agentPrompt({ endpoint, site_id, key }) {
    return [
      "Make this website tell Petitstats, my web analytics, when an AI robot reads one of its pages. AI robots do not run JavaScript, so it has to happen on the server.",
      "",
      "Find where every page request goes through on the server (proxy or middleware, a hook, a front controller…). If there is already one, extend it and keep what it does.",
      "",
      `For each GET request of a page whose User-Agent matches /${this.ROBOTS}/i, send this request:`,
      "",
      `POST ${endpoint}`,
      "Content-Type: application/json",
      JSON.stringify({ site_id, key, path: "<path of the page>", user_agent: "<User-Agent of the request>", ip: "<IP address of the visitor>" }, null, 2),
      "",
      "Rules",
      "- Skip the API routes, the assets and the files (images, scripts, robots.txt, sitemap.xml).",
      "- Send it in the background. The page must never wait for it, nor fail because of it. Ignore errors and give up after 5 seconds.",
      "- `ip` is the address of the robot, not of a proxy in front of the website. Check which header holds it here (CF-Connecting-IP, X-Real-IP, X-Forwarded-For). Petitstats uses it to tell the real ChatGPT from impostors.",
      "- `key` is a secret. Keep it on the server, never in code sent to the browser. If this project keeps its secrets in environment variables, do the same and tell me what to add.",
      "- If pages are served from a cache before reaching this code, tell me.",
      "",
      "Do not add any dependency. Then test it locally by requesting a page with the User-Agent \"ChatGPT-User/1.0\", and check that the request above answers with \"success\": true. Finish by telling me what you changed and what I have to do to put it online.",
    ].join("\n");
  },
};
window.AiSnippets = AiSnippets;
