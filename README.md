# The ScienceData Kubernetes service

This repository provides a supporting service for the ScienceData/ownCloud/Nextcloud app [user_pods](https://github.com/deic-dk/user_pods). The ScienceData Kubernetes service allows ScienceData users to conveniently process data off their ScienceData storage from their pods.

This repository contains manifests and utilities allowing the Kubernetes control plane servers to provide the service. These, in turn, rely on the services exposed by the ScienceData master server and data silos.

- Pods/containers can be started directly from the ScienceData [web interface](https://github.com/deic-dk/user_pods)
- A basic collection of pod manifests and associated images is provided, hosted on [GitHub](https://github.com/deic-dk/pod_manifests) and [Docker Hub](https://hub.docker.com/u/sciencedata) respectively
- Users are encouraged to add to this collection by extending the provided images or using the huge collection of images from Docker Hub
- Users can curl data directly from/to the "Home" directory on their ScienceData home server, with IP address "sciencedata" over a trusted/direct connection w/o username/password
- Users can log in to their containers via SSH with their private SSH key after uploading their public key
- A website/service running in a pod, on port 80, is inverse-proxied by https://kube.sciencedata.dk:PORT_NUMBER/
- Persistent storage is mounted via NFSv4.1 from the ScienceData home server

## Try it out (admin only)

```
run_pod -o testuser@dtu.dk -p www sciencedata_kubernetes/pod_manifests/ubuntu_sciencedata.yaml
```
```
get_containers
```
```
delete_pod ubuntu-focal-testuser-dtu-dk
```

## Try it out (user)

See [user_pods](https://github.com/deic-dk/user_pods) and [pod_manifests](https://github.com/deic-dk/pod_manifests)
## Public address: research network only

`commands/kube_public_gate` (run from `/etc/rc.local` on the master) drops new TCP connections to the master's public address(es) unless they come from 10.0.0.0/8 or a network in `/usr/local/etc/kube/allowed_nets.txt` (start from `commands/allowed_nets.txt.example`: the Danish research network; add partner networks locally). Ports 22 (sshd, `hosts.allow`) and 80 (certificate renewal) are not gated. The chain `SD_PUBLIC` (raw table) comes before the pods' allowed-address rules, which still apply within the allowed networks. After editing the list, run `kube_public_gate` again; `kube_public_gate --off` removes the gate.

## Who reaches a pod (firewall rules on kube)

Rules in kube's `raw PREROUTING` chain, per port (`pod_iptables`):

- **SSH and extra ports: closed by default.** run_pod adds a DROP rule for each, and an
  ACCEPT rule for the starting client's address (`-i`). Without `-i` they stay closed.
  `set_allowed_ips pod "a,b/24"` replaces the addresses; an empty list closes the ports;
  `0.0.0.0/0` opens them to everyone - only when asked for explicitly.
- **Web (https) port: public or private.** Private: like SSH. Public: no rules. Images
  meant to publish a site carry `catalog/public-web: "1"` in their manifest and start
  public; the others start private. `set_allowed_ips -w public|private` switches it and
  remembers the choice per pod name in `/usr/local/etc/kube/pod_web_access.txt`, which
  run_pod applies when a pod of that name starts again.
- get_containers reports the addresses (`allowed_ips`) and `web_access`; delete_pod
  removes the pod's rules.

## License relay (MATLAB and Mathematica licenses for the pods)

DTU's license servers (`license1.cc.dtu.dk:1711/1712` for MATLAB, `mathematica-ls.mbar.dtu.dk:16286`
for Mathematica) answer only inside DTU's network. A [chisel](https://github.com/jpillora/chisel)
client on `login.gbar.dtu.dk` dials out to a chisel server on kube and opens reverse ports there;
pods reach them as `licenses:1711`, `licenses:1712` and `licenses:16286` (Service `licenses`).

- `system_yaml/license_relay.yaml` - Services `licenses` and `license-relay`, the chisel server Deployment.
- `system_yaml/license-relay.caddy` - `/etc/caddy/sites/license-relay.caddy`: the tunnel endpoint on
  `https://kube.sciencedata.dk:4443`, open to gbar's addresses only.
- `commands/license_relay_client.sh` - run from cron on gbar; starts the client unless it runs.

The gbar user may open only those three ports (regex in `users.json`), nothing listens on a public
address, and the client pins the server's key fingerprint. Restricting the licenses to DTU users is
left to the images (the Jupyter start script checks the owner's domain; Mathematica sends the user
name) - kube's bridge CNI does not enforce NetworkPolicy.

Setup on kube (as root):

    mkdir -m 700 /root/license_relay && cd /root/license_relay
    P=$(openssl rand -hex 24)
    printf '{\n  "gbar:%s": ["^R:0\\\\.0\\\\.0\\\\.0:(1711|1712|16286)$"]\n}\n' "$P" > users.json
    kubectl run chisel-keygen --rm -i --quiet --restart=Never --image=jpillora/chisel:1.10.1 -- server --keygen - > key
    head -1 key    # expect a PEM line (-----BEGIN ... PRIVATE KEY-----)
    kubectl create secret generic license-relay --from-file=users.json --from-file=key
    kubectl apply -f /root/sciencedata_kubernetes/system_yaml/license_relay.yaml
    kubectl logs deploy/license-relay | grep -i fingerprint     # FINGERPRINT for the client
    cp /root/sciencedata_kubernetes/system_yaml/license-relay.caddy /etc/caddy/sites/ && systemctl restart caddy

On gbar: `~/bin/chisel` (release `chisel_1.10.1_linux_amd64.gz`, checksum from the release page),
`~/bin/license_relay_client.sh`, `~/.license_relay` (mode 600) with `CHISEL`, `AUTH=gbar:<P>` and
`FINGERPRINT`, and the crontab line `*/5 * * * * ~/bin/license_relay_client.sh >/dev/null 2>&1`.
