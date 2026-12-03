"""Local STARTTLS SMTP fixture. Never forwards messages to an external server."""
from pathlib import Path
from datetime import datetime,timedelta,timezone
import ssl,socket,threading,json
from cryptography import x509
from cryptography.x509.oid import NameOID
from cryptography.hazmat.primitives import hashes,serialization
from cryptography.hazmat.primitives.asymmetric import rsa
root=Path(__file__).resolve().parents[1]/'storage'/'tmp'/'smtp-test';root.mkdir(exist_ok=True)
key=rsa.generate_private_key(public_exponent=65537,key_size=2048)
name=x509.Name([x509.NameAttribute(NameOID.COMMON_NAME,'localhost')]);now=datetime.now(timezone.utc)
cert=x509.CertificateBuilder().subject_name(name).issuer_name(name).public_key(key.public_key()).serial_number(x509.random_serial_number()).not_valid_before(now-timedelta(days=1)).not_valid_after(now+timedelta(days=1)).add_extension(x509.SubjectAlternativeName([x509.DNSName('localhost')]),critical=False).add_extension(x509.BasicConstraints(ca=True,path_length=None),critical=True).sign(key,hashes.SHA256())
(root/'ca.pem').write_bytes(cert.public_bytes(serialization.Encoding.PEM));(root/'key.pem').write_bytes(key.private_bytes(serialization.Encoding.PEM,serialization.PrivateFormat.PKCS8,serialization.NoEncryption()))
context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);context.load_cert_chain(root/'ca.pem',root/'key.pem')
def client(conn):
    tls=False;recipient='';data=[]
    def send(text):conn.sendall((text+'\r\n').encode())
    try:
        send('220 localhost fixture');f=conn.makefile('rb')
        while line:=f.readline():
            text=line.decode().rstrip('\r\n');command=text.split(' ',1)[0].upper()
            if command in ('EHLO','HELO'):send('250-localhost\r\n250-AUTH PLAIN\r\n250 STARTTLS')
            elif command=='STARTTLS':
                send('220 Begin TLS');f.close();conn=context.wrap_socket(conn,server_side=True);f=conn.makefile('rb');tls=True
            elif command=='AUTH':
                if not tls:send('530 TLS required')
                elif len(text.split())<3:send('334');f.readline();send('235 Authenticated')
                else:send('235 Authenticated')
            elif command=='MAIL':send('250 OK')
            elif command=='RCPT':recipient=text;send('250 OK')
            elif command=='DATA':
                send('354 Send message')
                while (line:=f.readline()) not in (b'.\r\n',b''):data.append(line.decode())
                with (root/'messages.jsonl').open('a',encoding='utf-8') as log:log.write(json.dumps({'tls':tls,'recipient':recipient,'body':''.join(data)})+'\n')
                send('250 Accepted');data=[]
            elif command=='QUIT':send('221 Goodbye');break
            else:send('250 OK')
    finally:conn.close()
with socket.socket() as server:
    server.bind(('127.0.0.1',18587));server.listen();print('SMTP fixture ready on localhost:18587',flush=True)
    while True:threading.Thread(target=client,args=(server.accept()[0],),daemon=True).start()
