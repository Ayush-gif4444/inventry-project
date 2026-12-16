# TiDB Cloud SSL Certificates

Place your TiDB Cloud CA certificate file here.

## For macOS / Linux (this machine)
Copy your downloaded certificate to:
```
config/certs/isrgrootx1.pem
```

Then add to your `.env`:
```
DB_SSL_CA=config/certs/isrgrootx1.pem
```

## For Windows teammates
Share the `config/certs/isrgrootx1.pem` file with your Windows teammates (commit it to git or share it directly).

On Windows, they should set the path in their `.env` using forward slashes:
```
DB_SSL_CA=config/certs/isrgrootx1.pem
```

Or an absolute Windows path:
```
DB_SSL_CA=C:/xampp/htdocs/inventry-project/config/certs/isrgrootx1.pem
```

## Certificate source
This is the Let's Encrypt ISRG Root X1 certificate that TiDB Cloud uses for TLS connections.
Download from: https://letsencrypt.org/certs/isrgrootx1.pem
