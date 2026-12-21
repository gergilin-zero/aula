# printf '%s' '{"model":"qwen35-artex","think":false,"keep_alive":-1,"stream":false,"messages":[{"role":"user","content":"Enfileire uma acao de recon contra http://10.125.10.20:3000 usando a ferramenta add_intent."}],"tools":[{"type":"function","function":{"name":"add_intent","description":"Enfileira uma intencao/acao de pentest contra um alvo","parameters":{"type":"object","properties":{"target":{"type":"string"},"action":{"type":"string"}},"required":["target","action"]}}}]}' > /tmp/req.json

cat /tmp/req.json          # confere se saiu inteiro 

curl -s http://172.17.0.1:11434/api/chat -d @/tmp/req.json > /tmp/resp.json

python3 -c '
import json
d=json.load(open("/tmp/resp.json"))
m=d.get("message",{})
print("thinking  :", repr(m.get("thinking")))
print("tool_calls:", json.dumps(m.get("tool_calls"), ensure_ascii=False))
print("content   :", repr((m.get("content") or "")[:400]))
print("eval_count:", d.get("eval_count"), "| dur(s):", round((d.get("total_duration") or 0)/1e9,1))
'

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
