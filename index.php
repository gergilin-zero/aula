#

#!/usr/bin/env python3
# artex-nothink-shim.py
# Shim entre o ARTEX (formato OpenAI /v1/chat/completions) e o Ollama (/api/chat nativo).
# Injeta "think": false para desligar o thinking do qwen3.5 e preserva o tool-calling.
# Converte o tool_calls do Ollama (arguments = objeto) para o formato OpenAI (arguments = string).
# Apenas stdlib (sem pip). Rode no host; aponte a "URL base" do perfil do ARTEX para ele.
#
# Variaveis de ambiente (todas opcionais):
#   OLLAMA        destino do Ollama        (default http://127.0.0.1:11434)
#   LISTEN_HOST   interface de escuta      (default 0.0.0.0)
#   LISTEN_PORT   porta de escuta          (default 8899)
#   DISABLE_THINK 1/0 desliga o thinking   (default 1 -> manda think:false)
#   REQ_TIMEOUT   timeout p/ o Ollama (s)  (default 1800; geracao em CPU e lenta)

import json, os, time, uuid, urllib.request, urllib.error
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

OLLAMA        = os.environ.get("OLLAMA", "http://127.0.0.1:11434").rstrip("/")
LISTEN_HOST   = os.environ.get("LISTEN_HOST", "0.0.0.0")
LISTEN_PORT   = int(os.environ.get("LISTEN_PORT", "8899"))
DISABLE_THINK = os.environ.get("DISABLE_THINK", "1").lower() not in ("0", "false", "no")
REQ_TIMEOUT   = int(os.environ.get("REQ_TIMEOUT", "1800"))


def ollama_chat(payload):
    data = json.dumps(payload).encode("utf-8")
    req = urllib.request.Request(OLLAMA + "/api/chat", data=data,
                                 headers={"Content-Type": "application/json"})
    with urllib.request.urlopen(req, timeout=REQ_TIMEOUT) as r:
        return json.loads(r.read().decode("utf-8"))


def ollama_tags():
    req = urllib.request.Request(OLLAMA + "/api/tags")
    with urllib.request.urlopen(req, timeout=30) as r:
        return json.loads(r.read().decode("utf-8"))


def to_ollama_request(body):
    """OpenAI /v1/chat/completions  ->  Ollama /api/chat"""
    out = {
        "model":    body.get("model"),
        "messages": body.get("messages", []),
        "stream":   False,                 # sempre nao-stream p/ o Ollama; reemitimos SSE se preciso
        "think":    (not DISABLE_THINK),   # <- o pulo do gato
        "keep_alive": -1,
    }
    if body.get("tools"):
        out["tools"] = body["tools"]
    opts = {}
    for k_in, k_out in (("temperature", "temperature"), ("top_p", "top_p"),
                        ("top_k", "top_k"), ("max_tokens", "num_predict"),
                        ("seed", "seed"), ("stop", "stop")):
        if body.get(k_in) is not None:
            opts[k_out] = body[k_in]
    if opts:
        out["options"] = opts
    return out


def to_openai_message(msg):
    out = {"role": msg.get("role", "assistant"), "content": msg.get("content") or ""}
    tcs = msg.get("tool_calls") or []
    if tcs:
        conv = []
        for i, tc in enumerate(tcs):
            fn = tc.get("function", {})
            args = fn.get("arguments", {})
            if not isinstance(args, str):               # Ollama devolve objeto; OpenAI quer string
                args = json.dumps(args, ensure_ascii=False)
            conv.append({
                "id": tc.get("id") or ("call_" + uuid.uuid4().hex[:8]),
                "type": "function",
                "index": i,
                "function": {"name": fn.get("name", ""), "arguments": args},
            })
        out["tool_calls"] = conv
    return out


def to_openai_response(oll, model):
    msg = to_openai_message(oll.get("message", {}))
    finish = "tool_calls" if msg.get("tool_calls") else "stop"
    return {
        "id": "chatcmpl-" + uuid.uuid4().hex,
        "object": "chat.completion",
        "created": int(time.time()),
        "model": oll.get("model") or model,
        "choices": [{"index": 0, "message": msg, "finish_reason": finish}],
        "usage": {
            "prompt_tokens":     oll.get("prompt_eval_count", 0),
            "completion_tokens": oll.get("eval_count", 0),
            "total_tokens":      oll.get("prompt_eval_count", 0) + oll.get("eval_count", 0),
        },
    }


def to_openai_stream_payload(resp):
    """Resposta completa -> 2 chunks SSE (delta + finish) + [DONE], tudo de uma vez."""
    ch = resp["choices"][0]
    base = {"id": resp["id"], "object": "chat.completion.chunk",
            "created": resp["created"], "model": resp["model"]}
    c1 = dict(base); c1["choices"] = [{"index": 0, "delta": ch["message"], "finish_reason": None}]
    c2 = dict(base); c2["choices"] = [{"index": 0, "delta": {}, "finish_reason": ch["finish_reason"]}]
    return (b"data: " + json.dumps(c1, ensure_ascii=False).encode("utf-8") + b"\n\n"
            + b"data: " + json.dumps(c2, ensure_ascii=False).encode("utf-8") + b"\n\n"
            + b"data: [DONE]\n\n")


class H(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def log_message(self, fmt, *args):
        pass  # silencioso; remova para ver o log de requisicoes

    def _send_json(self, obj, code=200):
        b = json.dumps(obj, ensure_ascii=False).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(b)))
        self.end_headers()
        self.wfile.write(b)

    def do_GET(self):
        if self.path.rstrip("/").endswith("models"):
            try:
                tags = ollama_tags().get("models", [])
                data = [{"id": m.get("name"), "object": "model", "owned_by": "ollama"} for m in tags]
            except Exception:
                data = []
            return self._send_json({"object": "list", "data": data})
        return self._send_json({"status": "ok"})

    def do_POST(self):
        n = int(self.headers.get("Content-Length", "0"))
        raw = self.rfile.read(n) if n else b"{}"
        try:
            body = json.loads(raw.decode("utf-8") or "{}")
        except Exception as e:
            return self._send_json({"error": {"message": f"bad json: {e}"}}, 400)

        want_stream = bool(body.get("stream"))
        try:
            oll = ollama_chat(to_ollama_request(body))
        except urllib.error.HTTPError as e:
            detail = e.read().decode("utf-8", "ignore")
            return self._send_json({"error": {"message": f"ollama {e.code}: {detail}"}}, 502)
        except Exception as e:
            return self._send_json({"error": {"message": f"ollama unreachable: {e}"}}, 502)

        resp = to_openai_response(oll, body.get("model"))

        if not want_stream:
            return self._send_json(resp)

        payload = to_openai_stream_payload(resp)
        self.send_response(200)
        self.send_header("Content-Type", "text/event-stream")
        self.send_header("Cache-Control", "no-cache")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)


if __name__ == "__main__":
    print(f"[shim] ouvindo em {LISTEN_HOST}:{LISTEN_PORT}  ->  {OLLAMA}/api/chat  "
          f"(think={'false' if DISABLE_THINK else 'true'})")
    ThreadingHTTPServer((LISTEN_HOST, LISTEN_PORT), H).serve_forever()

#
<!DOCTYPE html>
<html>
    <head>
        <link rel="stylesheet" type="text/css" href="css/zero.css">
        <meta charset="UTF-8">
        <title>Zero</title>
    </head>
    <body background="https://images.wallpaperscraft.com/image/cat_roof_city_130750_1680x1050.jpg">
        <h1>Abra sua conta</h1>
        <?php?>
        <p>Testando</p>
        <form action="dados.php">
            <p>
                <label>Name:</label>
                <input type="text" name="name"/>
            </p>
            <p>
                <label>Sobrenome:</label>
                <input type="text" name="sobrenome"/>
            </p>
            <p>
                <label>E-mail:</label>
                <input type="email" name="email"/>
            </p>
            <p>
                <label>Senha:</label>
                <input type="password" name="password"/>
            </p>
            <input type="submit" />
        </form>
    </body>
</html>
