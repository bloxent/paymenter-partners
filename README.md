# Partners for Paymenter

Your partners sell your products in a shop of their own: their address, their name, their design, their prices. You run everything from one Paymenter and send the bills. Part of Bloxent, by Zrzur.

<!-- cover -->
![Partners for Paymenter: a shop for everyone who sells for you](art/cover.png)
<!-- /cover -->

## What your partners get

- **A shop that is theirs.** Their own domain or a name under yours, their logo, their colour, and with Roost any of its 51 designs. Nobody sees your name on the pages, except for the one line that says who sends the bill.
- **Their own prices.** They say how many percent they add, and see for every product what it costs, what they ask and what stays with them.
- **Their own range.** They choose which of your products they sell.
- **Letters in their name.** Bills, reminders and notes to their customers carry their name and lead to their address.
- **A book of their own.** What was sold, what came in, when it is ready. As credit in your shop, or as money if you allow it.
- **Seven languages**, on the phone as well.

## What you get

- **One shop to look after.** One Paymenter, one list of products, one place for tickets and servers. Nothing is installed twice.
- **The same price everywhere.** What the partner adds is in the card, the cart, the options, the set-up fee and the bill. What is sold keeps its price, also after an upgrade and when it is renewed at night.
- **Money that adds up.** The part of the partner is counted from what was really paid, before tax and after a discount. If a customer gets money back, the same part goes back too.
- **You decide.** Accept each partner or make them yourself, limit what they may add, give them a share of your own price, and say what they may sell.
- **Closed where it has to be.** Your administration, your blog and other pages of yours do not exist at the address of a partner.
- **Addresses that check themselves.** A shop opens as soon as its address leads to you, and you see when one stops.

<!-- pictures -->
## In pictures

### One partner, one shop

The same products as in your shop, at the address of the partner, with their name and their prices.

![The shop of a partner in a design with serif letters and gold](art/shop.webp)

### The next one looks like another company

Every partner chooses one of the designs of Roost and a colour.

![The shop of a second partner in another design](art/north.webp)

### And so does the third

One Paymenter behind all of them.

![The shop of a third partner in a third design](art/oak.webp)

### They see what stays with them

Your price, their price, and their part, for every product.

![The prices of a partner](art/prices.webp)

### Name, logo, colour, design

All of it chosen on one page, and the shop wears it at once.

![The page where a partner chooses the look](art/look.webp)

### A book that adds up

What came in, when it is ready, and one press to use it.

![The book of a partner](art/money.webp)

### All partners in one list

Who asks, whose address is missing, what they sell and what is ready for them.

![The list of partners in the administration](art/list.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install partners` on the command line. By hand:
<!-- /way -->

1. Enable **Partners** under **Extensions** and press **Save**. There you also choose the limits, the days to wait and whether money is paid out.
2. Let your web server answer for the addresses of your partners, see below.
3. Customers find **Your own shop** in their account and ask for one. You accept them under **Partners**, or make one yourself with **New partner**.

## The addresses

Your web server has to answer for an address, and there has to be a certificate for it. Two ways:

**Names under your domain**, like `cedar.partners.example.com`. Set one record `*.partners.example.com` to your server, take a wildcard certificate for it, and enter `partners.example.com` in the settings of this extension.

**Domains of the partners**, like `shop.cedar.example`. The partner sets a CNAME to your shop. Certificates then come by themselves with [Caddy](https://caddyserver.com) in front of Paymenter, which asks the shop first whether it knows the address:

```
{
    on_demand_tls {
        ask https://shop.example.com/bxpartners/known
    }
}

https:// {
    tls {
        on_demand
    }
    reverse_proxy 127.0.0.1:8080
}
```

Behind a proxy, enter its address in Paymenter under **Settings**, **Security**, **Trusted proxies**. Without it Paymenter does not learn which address was opened.

## Good to know

- **You stay the seller.** The bill names you, and one line at the foot of each partner shop says so. You can turn the line off, but in many countries customers have to be told with whom they make a contract. Ask somebody who knows your law.
- **Accounts are shared.** A customer has one account and can sign in at every address with it. Their services are the same everywhere.
- **Payment pages and robot checks** may be tied to one domain. If a provider asks for a list of domains, add those of your partners there.
- **Sign-in with other services** is hidden in partner shops, because those services only know your address.
- **Codes and discounts** work there too and make the part of the partner smaller in the same measure.
- **Roost** 3.0.3 or newer is needed for the designs. With another theme partners have their name, logo and colour.
- **Password letters** lead to your address, unless the partner has a name under your domain. Who owns a domain could send it elsewhere one day, and such a link opens an account.
- A partner shop whose address stops leading to you closes after a day and opens again by itself.
- When a partner shop closes, everything sold goes on. Customers find it in your shop, for the same price.

## Tried, and not tried

Tried in a real Paymenter 1.6.3: registration, order, bill and payment in the shop of a partner in a browser, prices with set-up fee, discount, share and upgrade, refunds in parts, payouts, letters, every page on a computer and a phone, in light and dark and in Arabic, and the address check over a real connection on the same machine.

Not tried: a real domain with Caddy and its certificates, a real payment provider at the address of a partner, and a payout to a real bank, which you make yourself.

## Tests

`tests/run.sh <container>` puts the extension into a local Paymenter and runs its tests there. Everything is rolled back at the end. Never on a shop with customers.

Bloxent by Zrzur. See `LICENSE`.
