#

pkill -f artex.py                 # mata o shim atual (alvo errado)
OLLAMA=http://172.17.0.1:11434 nohup ./artex.py > /tmp/shim.log 2>&1 &
cat /tmp/shim.log    

curl -s http://127.0.0.1:8899/v1/chat/completions -d @/tmp/req.json | python3 -m json.tool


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
