local now = tonumber(ARGV[1])
local action = ARGV[2]
local customer = ARGV[3]
local supplied = ARGV[4]
local tokenSeed = ARGV[5]
local capacity = tonumber(ARGV[6])
local maxWaiting = tonumber(ARGV[7])
local idle = tonumber(ARGV[8])
local duration = tonumber(ARGV[9])
local waitLimit = tonumber(ARGV[10])
local raw = redis.call('GET', KEYS[1])
local state = raw and cjson.decode(raw) or {
    active = {}, waiting = {}, paused = false, admissions = 0, wait_seconds = 0
}
local activeCount = 0
local function expires(session)
    return math.min(session.last_activity + idle, session.started + duration)
end

for id, session in pairs(state.active) do
    if expires(session) <= now then
        state.active[id] = nil
    else
        activeCount = activeCount + 1
    end
end

local waiting = {}
local waitingIndex = {}
for _, entry in ipairs(state.waiting) do
    if entry.joined + waitLimit > now then
        table.insert(waiting, entry)
        waitingIndex[entry.customer] = true
    end
end
state.waiting = waiting

if action == 'pause' then
    state.paused = supplied == 'true'
elseif action == 'leave' then
    local session = state.active[customer]
    if session and (supplied == '' or supplied == session.token) then
        state.active[customer] = nil
        activeCount = activeCount - 1
    elseif not session and supplied == '' and waitingIndex[customer] then
        for index, entry in ipairs(state.waiting) do
            if entry.customer == customer then
                table.remove(state.waiting, index)
                break
            end
        end
    end
end

local function admit()
    while not state.paused and activeCount < capacity and #state.waiting > 0 do
        local entry = table.remove(state.waiting, 1)
        state.active[entry.customer] = {
            started = now, last_activity = now, token = tokenSeed .. ':' .. entry.customer
        }
        state.admissions = state.admissions + 1
        state.wait_seconds = state.wait_seconds + now - entry.joined
        activeCount = activeCount + 1
        waitingIndex[entry.customer] = nil
    end
end
admit()

local errorCode = nil
if action == 'join' and not state.active[customer] and not waitingIndex[customer] then
    if #state.waiting >= maxWaiting then
        errorCode = 'full'
    else
        table.insert(state.waiting, { customer = customer, joined = now })
        admit()
    end
elseif action == 'require' or action == 'activity' then
    local session = state.active[customer]
    if not session or session.token ~= supplied then
        errorCode = 'expired'
    elseif action == 'activity' then
        session.last_activity = now
    end
end

redis.call('SET', KEYS[1], cjson.encode(state))
local session = state.active[customer]
local position = nil
for index, entry in ipairs(state.waiting) do
    if entry.customer == customer then
        position = index
        break
    end
end

return cjson.encode({
    error = errorCode, token = session and session.token or nil, expires = session and expires(session) or nil,
    position = position, active = activeCount, waiting = #state.waiting, capacity = capacity,
    paused = state.paused, average_wait = state.admissions > 0 and math.floor(state.wait_seconds / state.admissions) or nil
})
