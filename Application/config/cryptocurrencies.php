<?php

return [
    'bitcoin' => [
        'label' => 'Bitcoin (BTC)',
        'title' => 'What Is Bitcoin (BTC)?',
        'summary' => 'Learn what Bitcoin is, how BTC differs from a perpetual contract, and where to read more about mining, halving, wallets, and fees.',
        'related' => ['stablecoins', 'altcoins'],
        'sections' => [
            [
                'heading' => 'Bitcoin is a network and BTC is its native asset',
                'text' => 'Bitcoin is a peer-to-peer network for transferring value. BTC is the asset tracked by that network. Participants can verify the same transaction history by running compatible software that follows the network rules. An exchange balance, a wallet you control, and a BTC derivative are different ways to interact with the broader market around Bitcoin.',
                'source' => ['Bitcoin.org overview of how Bitcoin works', 'https://bitcoin.org/en/how-it-works'],
            ],
            [
                'heading' => 'Holding and transferring BTC',
                'text' => 'A balance on an exchange is managed through your exchange account. A self-custody wallet lets you control the keys used to authorize a transfer. Match the sending and receiving methods before moving BTC. An on-chain address, a Lightning invoice, and a wrapped token address correspond to different transfer methods.',
            ],
            [
                'heading' => 'BTC/USDT Spot and BTC perpetual contracts',
                'text' => 'BTC/USDT Spot quotes the price of one BTC in USDT and exchanges the two assets when an order fills. A BTC perpetual is a derivative contract whose exchange listing specifies its settlement asset, funding, and margin rules. If you use TradingView alerts, match the chart’s exchange and market to the bot’s settings, even when both listings use the BTCUSDT symbol.',
            ],
        ],
        'articles' => [
            'how-it-works' => [
                'label' => 'How Bitcoin works',
                'title' => 'How Bitcoin Transactions Work',
                'summary' => 'Follow a Bitcoin payment from signing to broadcast and confirmation, and learn why an exchange may credit a deposit later.',
                'related' => ['transaction-fees', 'mining'],
                'sections' => [
                    [
                        'heading' => 'A transaction spends earlier outputs',
                        'text' => 'A Bitcoin transaction spends existing unspent outputs and creates new ones. A wallet selects spendable outputs to cover the payment and its fee. It can create a change output when it spends more than the recipient should receive. The signatures or other spending conditions show that the transaction is authorized.',
                        'source' => ['Bitcoin developer guide to transactions', 'https://developer.bitcoin.org/devguide/transactions.html'],
                    ],
                    [
                        'heading' => 'Broadcast and confirmation are separate steps',
                        'text' => 'After a wallet broadcasts a valid transaction, it can be relayed by nodes before a miner includes it in a block. Inclusion gives the transaction one confirmation. Each block built on top adds another. Nodes check the block and transactions against the rules before accepting them locally.',
                        'source' => ['Bitcoin developer guide to the block chain', 'https://developer.bitcoin.org/devguide/block_chain.html'],
                    ],
                    [
                        'heading' => 'When an exchange credits a deposit',
                        'text' => 'An exchange can wait for its required confirmation count before crediting an on-chain deposit. If a transfer appears in an explorer and the exchange balance has yet to update, compare the confirmation count, transaction ID, network, and receiving address with the exchange’s deposit record.',
                        'source' => ['Bitcoin developer guide to payment processing', 'https://developer.bitcoin.org/devguide/payment_processing.html'],
                    ],
                ],
            ],
            'mining' => [
                'label' => 'Bitcoin mining',
                'title' => 'How Bitcoin Mining and Proof of Work Function',
                'summary' => 'Learn how miners build candidate blocks, what proof of work verifies, and how transaction fees and the subsidy make up the block reward.',
                'related' => ['halving', 'how-it-works'],
                'sections' => [
                    [
                        'heading' => 'Miners construct and hash candidate blocks',
                        'text' => 'A miner selects transactions and builds a candidate block that references a previous block. Mining equipment repeatedly hashes different candidate headers in search of a result that meets the network target. When a miner finds suitable proof of work, it can broadcast the candidate block.',
                        'source' => ['Bitcoin developer guide to mining', 'https://developer.bitcoin.org/devguide/mining.html'],
                    ],
                    [
                        'heading' => 'Full nodes enforce the rules',
                        'text' => 'A node checks the proof of work, transactions, and reward before it accepts a block. When there are competing valid branches, nodes follow the valid chain with the most accumulated proof of work. Bitcoin adjusts difficulty every 2,016 blocks to keep average block time near ten minutes as mining activity changes.',
                        'source' => ['Bitcoin developer guide to the block chain', 'https://developer.bitcoin.org/devguide/block_chain.html'],
                    ],
                    [
                        'heading' => 'What the block reward contains',
                        'text' => 'A valid block allows the miner to claim the block subsidy plus fees from the transactions it includes. The subsidy creates new BTC according to the protocol schedule. Fees are paid from the value already spent by those transactions. A halving changes the subsidy component.',
                    ],
                ],
            ],
            'halving' => [
                'label' => 'Bitcoin halving',
                'title' => 'Bitcoin Halving and the Block Subsidy',
                'summary' => 'Learn why Bitcoin’s block subsidy changes every 210,000 blocks and how a halving differs from changes in transaction fees or BTC balances.',
                'related' => ['mining', 'history'],
                'sections' => [
                    [
                        'heading' => 'The schedule is measured in blocks',
                        'text' => 'On Bitcoin mainnet, the subsidy halves every 210,000 blocks. The interval works out to roughly four years at the network’s target block pace. Dates are estimates because the protocol uses block height and individual blocks can arrive sooner or later than expected.',
                        'source' => ['Bitcoin Core mainnet parameters', 'https://github.com/bitcoin/bitcoin/blob/master/src/kernel/chainparams.cpp'],
                    ],
                    [
                        'heading' => 'What changed at block 840,000',
                        'text' => 'With block 840,000 in April 2024, the subsidy went from 6.25 BTC to 3.125 BTC per block. Existing balances stayed the same. The total block reward also includes fees from the transactions in the block, which vary with transaction activity and fee rates.',
                        'source' => ['Historical record for Bitcoin block 840,000', 'https://www.blockchain.com/explorer/blocks/btc/0000000000000000000320283a032748cef8227873ff4872689bf23f1cda83a5'],
                    ],
                    [
                        'heading' => 'Use the schedule to understand issuance',
                        'text' => 'The schedule describes how quickly the protocol creates new BTC. Exchange prices, liquidity, and mining costs can change independently. Use the block height when identifying the halving, and use market data for questions about trading conditions around that event.',
                    ],
                ],
            ],
            'wallets' => [
                'label' => 'Bitcoin wallets',
                'title' => 'Bitcoin Wallets, Private Keys and Backups',
                'summary' => 'Compare custodial and self-custody Bitcoin wallets, learn what recovery information does, and check the receiving address before sending.',
                'related' => ['how-it-works', 'transaction-fees'],
                'sections' => [
                    [
                        'heading' => 'Who controls the keys?',
                        'text' => 'A Bitcoin wallet helps create addresses and manage the keys or signing arrangements used to spend BTC. A custodial service controls the keys and gives you account access. In self-custody, you control the signing keys or devices. The provider’s recovery process and your own backup responsibilities depend on that arrangement.',
                        'source' => ['Bitcoin developer guide to wallets', 'https://developer.bitcoin.org/devguide/wallets.html'],
                    ],
                    [
                        'heading' => 'Back up the wallet before relying on it',
                        'text' => 'Follow the wallet’s documented backup and recovery instructions. Some wallets use a recovery phrase, while others need a wallet file or additional information. Store recovery material in a controlled location and keep it private. Someone who gains the ability to sign from that wallet may be able to spend its BTC.',
                        'source' => ['Bitcoin.org wallet security guide', 'https://bitcoin.org/en/secure-your-wallet'],
                    ],
                    [
                        'heading' => 'Check the destination and fee',
                        'text' => 'Generate or copy the receiving address from the intended wallet or exchange, then verify it in the sending wallet’s confirmation screen. Make sure both services support the same transfer method. Review the fee, amount, and minimum before confirming, especially when you are using a new destination.',
                    ],
                ],
            ],
            'transaction-fees' => [
                'label' => 'Bitcoin transaction fees',
                'title' => 'How Bitcoin Transaction Fees Work',
                'summary' => 'Understand satoshis per virtual byte, why Bitcoin network fees vary, and how to distinguish them from exchange withdrawal fees.',
                'related' => ['wallets', 'mining'],
                'sections' => [
                    [
                        'heading' => 'Fee rate and total fee measure different things',
                        'text' => 'The fee is the amount spent by the inputs minus the amount assigned to outputs. Wallets commonly quote the fee rate in satoshis per virtual byte (sat/vB). For example, a 150-vB transaction at 10 sat/vB pays 1,500 satoshis. BTC sent is separate from the virtual size of the transaction.',
                        'source' => ['Bitcoin Optech overview of fee estimation', 'https://bitcoinops.org/en/topics/fee-estimation/'],
                    ],
                    [
                        'heading' => 'Network demand affects confirmation time',
                        'text' => 'Pending transactions compete for limited block space. A higher fee rate often improves the chance of earlier inclusion. Confirmation time still depends on competing transactions, miner selection, and when blocks are found. Treat a wallet fee estimate as a target based on the information it has at the time.',
                        'source' => ['Bitcoin developer guide to transactions', 'https://developer.bitcoin.org/devguide/transactions.html'],
                    ],
                    [
                        'heading' => 'Read the exchange withdrawal preview',
                        'text' => 'When withdrawing through an exchange, compare the charge shown on the withdrawal preview with the amount the recipient will receive. That charge is set by the exchange. It can differ from a direct wallet’s network fee, especially when the exchange groups withdrawals in one transaction.',
                    ],
                ],
            ],
            'history' => [
                'label' => 'Bitcoin history',
                'title' => 'A Short History of Bitcoin',
                'summary' => 'Trace Bitcoin from the whitepaper and early network to protocol upgrades and the block subsidy schedule that continues to govern new issuance.',
                'related' => ['how-it-works', 'halving'],
                'sections' => [
                    [
                        'heading' => 'The whitepaper and early network',
                        'text' => 'Satoshi Nakamoto’s whitepaper described a way to make peer-to-peer payments using a shared history of transactions and proof of work. The network began operating in 2009. Its first block is known as the genesis block, the starting point against which the later block history is linked.',
                        'source' => ['The original Bitcoin whitepaper', 'https://bitcoin.org/en/bitcoin-paper'],
                    ],
                    [
                        'heading' => 'SegWit changed how signatures are represented',
                        'text' => 'Segregated Witness, or SegWit, changed how spending signatures and other witness data are represented in transactions. That change addressed a form of transaction malleability that affected how transaction IDs could be relied on before confirmation. The Bitcoin Core 0.13.1 release documents the rules that prepared the network for deployment.',
                        'source' => ['Bitcoin Core 0.13.1 release notes', 'https://bitcoincore.org/en/releases/0.13.1/'],
                    ],
                    [
                        'heading' => 'Taproot added another way to authorize spending',
                        'text' => 'Taproot introduced a new output type and added support for Schnorr signatures and script paths. Bitcoin Core 0.21.1 included the activation parameters. Following protocol changes through release notes and block history helps distinguish published proposals, software support, and actual activation on the network.',
                        'source' => ['Bitcoin Core 0.21.1 release notes', 'https://bitcoincore.org/en/releases/0.21.1/'],
                    ],
                ],
            ],
        ],
    ],
    'ethereum' => [
        'label' => 'Ethereum (ETH)',
        'title' => 'Ethereum (ETH) and the Ethereum Network',
        'summary' => 'Understand what ETH does, how Ethereum handles smart contracts and fees, and which network to check before making a deposit.',
        'related' => ['bitcoin', 'stablecoins'],
        'sections' => [
            [
                'heading' => 'Ethereum and Ether',
                'text' => 'Ethereum is a blockchain that runs smart contracts. Ether (ETH) is its native asset and is used to pay transaction fees on Ethereum mainnet. Ethereum uses proof of stake, where validators participate by staking ETH. Tokens issued by smart contracts, such as many stablecoins, can share the same network while having separate balances and contract addresses.',
                'source' => ['Ethereum’s guide to Ether', 'https://ethereum.org/what-is-ether/'],
            ],
            [
                'heading' => 'What Ethereum gas pays for',
                'text' => 'Gas measures the work a transaction requires. The fee combines how much gas is used with the price paid per unit. A token transfer or smart-contract interaction can use more gas than sending ETH directly. When sending a token from a self-custody wallet on Ethereum mainnet, check that the sending wallet also has ETH for the network fee.',
                'source' => ['Ethereum gas documentation', 'https://ethereum.org/developers/docs/gas/'],
            ],
            [
                'heading' => 'Why the network matters for ETH deposits',
                'text' => 'An exchange may list ETH deposits through Ethereum mainnet and through some Layer 2 networks. An address can look identical on two networks while the exchange credits only the network selected on its deposit screen. Confirm the network, minimum deposit, and any fee before sending. For ETH/USDT orders, also confirm whether the listing is Spot or a perpetual contract.',
                'source' => ['Ethereum Layer 2 guide', 'https://ethereum.org/layer-2/'],
            ],
        ],
        'articles' => [
            'gas-fees' => [
                'label' => 'Ethereum gas fees',
                'title' => 'How to Calculate Ethereum Mainnet Gas Fees',
                'summary' => 'Learn how to read gas used, the base fee, the priority fee, and the fee cap on an Ethereum mainnet transaction.',
                'related' => [],
                'sections' => [
                    [
                        'heading' => 'Read gas used and the effective price',
                        'text' => 'Gas units measure the work the transaction did. The effective price per unit includes the protocol’s base fee and the priority fee actually paid. A basic ETH transfer using 21,000 gas at an effective price of 25 gwei per gas costs 525,000 gwei, or 0.000525 ETH. Token transfers and contract calls can use a different amount of gas.',
                        'source' => ['Ethereum gas and fee calculations', 'https://ethereum.org/developers/docs/gas/'],
                    ],
                    [
                        'heading' => 'Read the fee cap before confirming',
                        'text' => 'A wallet can show a maximum fee per gas to cap the price you are willing to pay. The receipt records the gas used and effective price for the transaction that was included. Compare the fee estimate with that receipt when reviewing why one transfer cost more than another.',
                    ],
                    [
                        'heading' => 'Check where the fee applies',
                        'text' => 'This calculation describes Ethereum mainnet. A Layer 2 network can have its own execution costs and charges associated with publishing data to Ethereum. An exchange can also quote a separate withdrawal charge. Check the selected network and the service’s withdrawal preview before comparing costs.',
                        'source' => ['Ethereum Layer 2 guide', 'https://ethereum.org/layer-2/'],
                    ],
                ],
            ],
        ],
    ],
    'solana' => [
        'label' => 'Solana (SOL)',
        'title' => 'Solana (SOL) and the Solana Network',
        'summary' => 'Learn what SOL is used for, how Solana identifies token assets, and what to confirm before using a SOL trading pair.',
        'related' => ['ethereum', 'stablecoins'],
        'sections' => [
            [
                'heading' => 'What SOL does',
                'text' => 'SOL is the native asset of the Solana blockchain. It is used to pay network fees and can be delegated through the staking system. Each Solana transaction has a base fee in SOL. A wallet or application can add a priority fee to improve the chance that a transaction is processed sooner during demand.',
                'source' => ['Solana transaction fee documentation', 'https://solana.com/developers/docs/core/fees'],
            ],
            [
                'heading' => 'Identify tokens by mint address',
                'text' => 'A Solana token is identified on-chain by its mint address. Two tokens can share the same ticker or icon, so check the mint address against the issuer’s documentation before using a token. When sending from a self-custody wallet, leave enough SOL for the fee and confirm the exchange accepts the Solana version of the asset.',
                'source' => ['Solana token documentation', 'https://solana.com/developers/docs/tokens'],
            ],
            [
                'heading' => 'Check the SOL market and symbol',
                'text' => 'On SOL/USDT Spot, SOL is the asset being priced and USDT is the quote currency. A SOL perpetual can use the same underlying price while having its own funding, order-size rules, and margin requirements. Match the alert to the exchange and market chosen for the bot, and check that the exact pair or contract is available in that account.',
            ],
        ],
        'articles' => [
            'token-transfers' => [
                'label' => 'Solana token transfers',
                'title' => 'Check a Solana Token Transfer Before Sending',
                'summary' => 'Verify the mint address, destination, Solana fee balance, and the exchange’s deposit requirements before transferring a token.',
                'related' => [],
                'sections' => [
                    [
                        'heading' => 'Verify the mint and receiving instructions',
                        'text' => 'A mint address identifies the exact token on Solana. Compare the issuer’s published mint with what your wallet reports and check that the recipient accepts that version. If the recipient is an exchange, use the deposit instructions for that asset on the Solana network, including any information the service asks you to supply.',
                        'source' => ['Solana documentation on mints and token accounts', 'https://solana.com/developers/docs/tokens'],
                    ],
                    [
                        'heading' => 'Review the wallet’s fee and account creation',
                        'text' => 'A self-custody wallet usually needs SOL available to pay transaction fees. If the destination needs a token account for that mint, the wallet may also show a separate SOL amount for creating it. Review the transaction preview and the amount the destination will receive before confirming.',
                    ],
                    [
                        'heading' => 'Check the recipient’s deposit record',
                        'text' => 'Save the transaction signature and check its status on the Solana network. If the recipient has an exchange account, check the exchange deposit history as well. Compare the mint, recipient, and deposit requirements before taking further action if the transfer is confirmed on-chain and the balance has yet to update.',
                        'source' => ['Solana guide to transactions', 'https://solana.com/developers/docs/core/transactions'],
                    ],
                ],
            ],
        ],
    ],
    'xrp' => [
        'label' => 'XRP',
        'title' => 'XRP and XRP Ledger Destination Tags',
        'summary' => 'Learn how XRP works on the XRP Ledger and when a deposit needs both a receiving address and a destination tag.',
        'related' => ['solana', 'altcoins'],
        'sections' => [
            [
                'heading' => 'XRP on the XRP Ledger',
                'text' => 'XRP is the native asset of the XRP Ledger. It can move between ledger accounts and is used for ledger transaction costs. Validators agree on ledger updates through consensus. The ledger also supports issued assets, so an asset held on the XRP Ledger can have an issuer and a separate identity from XRP.',
                'source' => ['XRP Ledger overview of XRP', 'https://xrpl.org/about/xrp'],
            ],
            [
                'heading' => 'When to enter a destination tag',
                'text' => 'An exchange can use a shared XRP Ledger address for deposits. The destination tag tells that exchange which customer account to credit. If the deposit screen shows a tag, copy the address and tag together. A transfer with a missing or incorrect tag may require the recipient to investigate and credit it manually, subject to their recovery process.',
                'source' => ['XRP Ledger destination tag documentation', 'https://xrpl.org/docs/concepts/transactions/source-and-destination-tags'],
            ],
            [
                'heading' => 'Confirm the XRP market before creating an alert',
                'text' => 'An XRP/USDT Spot listing and an XRP perpetual are separate instruments. Look up the exact symbol, order minimum, and market type. The deposit address and tag are only for moving XRP to the exchange. TradingView alerts and bot settings use the market symbol.',
            ],
        ],
    ],
    'bnb' => [
        'label' => 'BNB',
        'title' => 'BNB and BNB Smart Chain',
        'summary' => 'Understand how BNB pays gas on BNB Smart Chain, how BEP-20 transfers work, and which checks apply to BNB trading and withdrawals.',
        'related' => ['ethereum', 'stablecoins'],
        'sections' => [
            [
                'heading' => 'What BNB does on BNB Smart Chain',
                'text' => 'BNB is the native asset used to pay gas on BNB Smart Chain (BSC). BSC supports Ethereum-compatible smart contracts, and many assets on it use the BEP-20 token standard. To send a BEP-20 token from a self-custody wallet on BSC, the sending wallet generally needs BNB to pay the network fee.',
                'source' => ['BNB Smart Chain introduction', 'https://docs.bnbchain.org/bnb-smart-chain/introduction/'],
            ],
            [
                'heading' => 'Match the BSC network on both ends',
                'text' => 'BSC and Ethereum can use identical-looking addresses. If a recipient specifies BNB Smart Chain or BEP-20, choose the corresponding network on the withdrawal screen. For a token transfer, verify the contract and network with the receiving service and confirm that deposits for that combination are open.',
                'source' => ['BNB Smart Chain network guide', 'https://docs.bnbchain.org/bnb-smart-chain/developers/quick-guide/'],
            ],
            [
                'heading' => 'Separate network fees from exchange fees',
                'text' => 'Gas pays for a transaction on BSC. An exchange may set a separate withdrawal fee and may offer account-specific trading discounts for paying fees in BNB. Check the current exchange schedule and the order or withdrawal preview before comparing costs.',
                'source' => ['Binance Spot trading fee schedule', 'https://www.binance.com/en/fee/trading'],
            ],
        ],
    ],
    'dogecoin' => [
        'label' => 'Dogecoin (DOGE)',
        'title' => 'Dogecoin (DOGE), Wallets and Network Transfers',
        'summary' => 'Learn how the Dogecoin network works, how to check a native DOGE transfer, and what a DOGE/USDT listing represents.',
        'related' => ['bitcoin', 'altcoins'],
        'sections' => [
            [
                'heading' => 'What Dogecoin is',
                'text' => 'Dogecoin is an independent proof-of-work blockchain, and DOGE is its native currency. Dogecoin supports merged mining, which allows compatible miners to work on Dogecoin and another compatible proof-of-work chain, such as Litecoin, using the same mining work. Sending native DOGE still uses the Dogecoin network and its addresses.',
                'source' => ['Dogecoin mining guide', 'https://dogecoin.com/dogepedia/how-tos/mining-dogecoin/'],
            ],
            [
                'heading' => 'Check the DOGE deposit and wallet backup',
                'text' => 'For a native DOGE deposit, choose Dogecoin on the receiving exchange and copy the address shown for that network. Check the minimum deposit and any confirmation requirement. If you hold DOGE in a wallet you control, use that wallet’s backup procedure and keep the backup private.',
                'source' => ['Dogecoin wallet backup guide', 'https://dogecoin.com/dogepedia/articles/how-to-backup-a-wallet/'],
            ],
            [
                'heading' => 'Compare DOGE trading pairs carefully',
                'text' => 'DOGE/USDT quotes the price of DOGE in USDT. The pair symbol alone does not tell you the order-book depth, fees, or whether the market is Spot or perpetual. Check those details on the specific venue and market before using the symbol in an automated alert.',
            ],
        ],
    ],
    'stablecoins' => [
        'label' => 'Stablecoins',
        'title' => 'Stablecoins, USDT and USDC',
        'summary' => 'Learn what a stablecoin peg means, how to compare USDT and USDC networks, and why the same ticker can represent different tokens.',
        'related' => ['bitcoin', 'ethereum'],
        'sections' => [
            [
                'heading' => 'What a stablecoin peg means',
                'text' => 'A stablecoin aims to follow a reference value, often one US dollar. Its exchange price can move away from that target. Before relying on a stablecoin as a quote currency or balance, check how it is backed, who can redeem it directly, and which conditions or minimums apply. A deposit on an exchange and redemption through an issuer are different processes.',
                'source' => ['BIS research on stablecoins and their pegs', 'https://www.bis.org/publications/paper-141-will-real-stablecoin-please-stand-up'],
            ],
            [
                'heading' => 'Check the USDT or USDC transfer network',
                'text' => 'USDT and USDC are each available on multiple blockchains. Select the same token and network at the sending and receiving ends. A bridged version can have a different contract address and may be treated as a separate asset by a service. Compare the contract or mint against the issuer’s list before transferring.',
                'source' => ['Tether’s supported protocols', 'https://tether.to/en/supported-protocols/'],
            ],
            [
                'heading' => 'USDT and USDC quote pairs are distinct',
                'text' => 'A BTC/USDT order spends or receives USDT, while BTC/USDC uses USDC. Each pair has its own order book, fee treatment, and available balance. If an automation uses a USDT-quoted symbol, verify which currency the exchange expects for the order or contract and check that the correct balance is available.',
                'source' => ['Circle’s list of USDC networks', 'https://www.circle.com/multi-chain-usdc'],
            ],
        ],
    ],
    'altcoins' => [
        'label' => 'Altcoins',
        'title' => 'Altcoins and How to Compare Crypto Assets',
        'summary' => 'Learn what altcoins are and how to check a coin or token’s network, market availability, order-book depth, and custody.',
        'related' => ['bitcoin', 'stablecoins'],
        'sections' => [
            [
                'heading' => 'What people mean by altcoin',
                'text' => 'Altcoin commonly means a cryptocurrency other than Bitcoin. The term covers very different assets. A native coin belongs to a blockchain and may pay its fees, while a token can be issued on a network through a smart contract. Start by identifying the exact asset, network, and contract or mint address where applicable.',
                'source' => ['Texas State Securities Board crypto glossary', 'https://ssb.texas.gov/cryptocurrency-resources-glossary'],
            ],
            [
                'heading' => 'Compare the actual market',
                'text' => 'Check the pair and its quote currency, then compare the spread and order-book depth on the exchange you plan to use. The spread is the gap between the best bid and ask. Depth shows how much is available near those prices. A shallow book can cause a market order to fill across multiple prices, especially for larger orders.',
            ],
            [
                'heading' => 'Check custody and transfer support',
                'text' => 'A listing can remain visible when deposits or withdrawals are paused. Check current transfer status, minimums, fees, and supported networks on both ends. If you move an asset off an exchange, understand who controls the private keys and how the receiving wallet is backed up. For a bot, check the exact exchange, market type, and symbol before enabling order alerts.',
                'source' => ['Investor.gov guide to crypto asset custody', 'https://www.investor.gov/introduction-investing/general-resources/news-alerts/alerts-bulletins/investor-bulletins/crypto-asset-custody-basics-retail-investors-investor-bulletin-0'],
            ],
        ],
    ],
];
