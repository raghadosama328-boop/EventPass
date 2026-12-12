const {useState,useEffect}=React;

$(function(){
  document.body.classList.add('eventpass-ready');
});

// API Client
class ApiClient {
  constructor(baseUrl='api/index.php') {
    this.baseUrl = baseUrl;
    this.csrfToken = '';
  }

  async request(action,method='GET',data=null,params={}) {
    const url=this.baseUrl+'?'+new URLSearchParams({action,...params});
    const response=await fetch(url,{
      method,
      credentials:'same-origin',
      headers:{
        'Content-Type':'application/json',
        ...(method.toUpperCase()==='POST' && this.csrfToken
          ? {'X-CSRF-Token':this.csrfToken} : {})
      },
      body:data?JSON.stringify(data):undefined
    });

    const result=await response.json();
    if(result.csrf_token) this.csrfToken=result.csrf_token;

    if(!response.ok||!result.success)
      throw Error(result.message||'Request failed');

    return result;
  }
}

// Event Model
class EventModel {
  constructor(data) {
    this.id = Number(data.event_id);
    this.title = data.title || '';
    this.description = data.description || '';
    this.location = data.location || '';
    this.category = data.category || '';
    this.eventDate = data.event_date || '';
    this.data = data;
  }

  matchesFilters({search='',category='',dateMode='all'}={}) {
    const query=search.trim().toLowerCase();

    const matchesText=!query||
      [this.title,this.description,this.location]
      .some(value=>String(value).toLowerCase().includes(query));

    const matchesCategory=!category||this.category===category;

    // FIX: Extract the date only, without the time.
    // Database example: 2027-01-20 10:00:00
    const dateOnly=String(this.eventDate).substring(0,10);

    const eventDay=new Date(dateOnly+'T00:00:00');
    const today=new Date();

    today.setHours(0,0,0,0);

    const validDate=!isNaN(eventDay.getTime());

    const matchesDate=
      dateMode==='all' ||
      (validDate && dateMode==='upcoming' && eventDay>=today) ||
      (validDate && dateMode==='past' && eventDay<today);

    return matchesText&&matchesCategory&&matchesDate;
  }
}

// Registration Service
class RegistrationService {
  constructor(client) {
    this.client = client;
  }

  async register(eventId) {
    return this.client.request(
      'event_register','POST',
      {event_id:Number(eventId)}
    );
  }

  async cancel(registrationId) {
    return this.client.request(
      'cancel','POST',
      {registration_id:Number(registrationId)}
    );
  }

  async getMyPasses() {
    const result=await this.client.request('passes');
    return result.passes;
  }
}

const apiClient=new ApiClient();
const registrationService=new RegistrationService(apiClient);
const api=(...args)=>apiClient.request(...args);

// Main App
function App() {
  const [user,setUser]=useState(null);
  const [page,setPage]=useState('dashboard');
  const [busy,setBusy]=useState(true);
  const [msg,setMsg]=useState('');

  const note=t=>{
    setMsg(t);
    window.setTimeout(()=>setMsg(''),3500);
  };

  useEffect(()=>{
    api('me')
      .then(x=>setUser(x.user))
      .catch(()=>{})
      .finally(()=>setBusy(false));
  },[]);

  async function logout(){
    await api('logout','POST');
    setUser(null);
    setPage('dashboard');
  }

  if(busy)
    return <p className="center">Loading EventPass...</p>;

  if(!user)
    return <Auth setUser={setUser}/>;

  const titles={
    dashboard:'Dashboard',
    events:'Browse Events',
    passes:'My Passes',
    profile:'Profile',
    manage:'Manage Events',
    users:'Users & Statistics'
  };

  return <div className="app-shell">

    <aside className="sidebar">

      <div className="brand">
        Event<span>Pass</span>
      </div>

      <div className="profile-chip">
        <div className="avatar">
          {user.name.charAt(0).toUpperCase()}
        </div>
        <div>
          <b>{user.name}</b>
          <small>
            {user.role==='admin'?'Administrator':'User'}
          </small>
        </div>
      </div>

      <div className="menu-label">MAIN MENU</div>

      {[
        'dashboard',
        'events',
        'passes',
        'profile',
        ...(user.role==='admin'?['manage','users']:[])
      ].map(p=>
        <button
          key={p}
          className={'nav-link '+(page===p?'active':'')}
          onClick={()=>setPage(p)}
        >
          <span className="nav-icon">
            {({
              dashboard:'▦',
              events:'⌕',
              passes:'▤',
              profile:'◉',
              manage:'＋',
              users:'♙'
            })[p]}
          </span>
          {titles[p]}
        </button>
      )}

      <button className="logout" onClick={logout}>
        ↪ &nbsp; Log out
      </button>

    </aside>

    <main className="main-content">

      <header className="page-header">
        <div>
          <h1>{titles[page]}</h1>
          <p>Welcome back, {user.name}</p>
        </div>

        <div className="header-user">
          <div className="avatar">
            {user.name.charAt(0).toUpperCase()}
          </div>
          <div>
            <b>{user.name}</b>
            <small>
              {user.role==='admin'?'Admin':'User'}
            </small>
          </div>
        </div>
      </header>

      {msg&&<div className="notice">{msg}</div>}

      {page==='dashboard'&&
        <Dashboard setPage={setPage} note={note}/>
      }

      {page==='events'&&<Browse note={note}/>}

      {page==='passes'&&<Passes note={note}/>}

      {page==='profile'&&
        <Profile user={user} setUser={setUser} note={note}/>
      }

      {page==='manage'&&user.role==='admin'&&
        <Manage note={note}/>
      }

      {page==='users'&&user.role==='admin'&&
        <Users note={note}/>
      }

    </main>
  </div>;
}

// Authentication
function Auth({setUser}) {
  let[mode,M]=useState('login');
  let[f,F]=useState({name:'',email:'',password:''});
  let[err,E]=useState('');

  async function submit(e) {
    e.preventDefault();

    try {
      let r=await api(mode,'POST',f);
      setUser(r.user);
    } catch(x) {
      E(x.message);
    }
  }

  return <div className="auth">
    <form onSubmit={submit}>
      <h1>Event<span>Pass</span></h1>

      <p>
        {mode==='login'
          ?'Sign in to your account'
          :'Create your account'}
      </p>

      {mode==='register'&&
        <label>Name
          <input
            required
            value={f.name}
            onChange={e=>F({...f,name:e.target.value})}
          />
        </label>
      }

      <label>Email
        <input
          type="email"
          required
          value={f.email}
          onChange={e=>F({...f,email:e.target.value})}
        />
      </label>

      <label>Password
        <input
          type="password"
          minLength="6"
          required
          value={f.password}
          onChange={e=>F({...f,password:e.target.value})}
        />
      </label>

      {err&&<p className="error">{err}</p>}

      <button className="primary">
        {mode==='login'?'Log in':'Register'}
      </button>

      <p className="switch">
        {mode==='login'?'No account?':'Already registered?'}
        {' '}
        <a onClick={()=>{
          M(mode==='login'?'register':'login');
          E('');
        }}>
          {mode==='login'?'Register':'Log in'}
        </a>
      </p>
    </form>
  </div>;
}

// Statistics
function Stat({label,value}) {
  return <div className="stat-card">
    <span>{label}</span>
    <strong>{value??0}</strong>
  </div>;
}

// Event Filters
function EventFilters({
  search,setSearch,
  category,setCategory,
  dateMode,setDateMode
}) {
  return <div className="filters">

    <input
      value={search}
      onChange={e=>setSearch(e.target.value)}
      placeholder="Search events..."
    />

    <select
      value={category}
      onChange={e=>setCategory(e.target.value)}
    >
      <option value="">All categories</option>

      {['Workshop','Career','Technology','Other'].map(x=>
        <option key={x} value={x}>{x}</option>
      )}
    </select>

    <select
      value={dateMode}
      onChange={e=>setDateMode(e.target.value)}
    >
      <option value="all">All dates</option>
      <option value="upcoming">Upcoming</option>
      <option value="past">Past</option>
    </select>

  </div>;
}

// Event Card
function EventCard({event,registered,onRegister,onCancel}) {
  return <article className="event-card">

    <div className="event-card-top">
      <span className="category-pill">{event.category}</span>

      <span className="event-date">
        {new Date(event.event_date).toLocaleDateString()}
      </span>
    </div>

    <h3>{event.title}</h3>

    <p>
      {event.description||
        'Join this event and be part of the experience.'}
    </p>

    <div className="event-meta">
      <span>⌖ {event.location}</span>
      <span>♧ {event.seats_left} seats left</span>
    </div>

    <div className="event-card-footer">

      {registered?
        <button
          className="button-secondary"
          onClick={()=>onCancel(registered.registration_id)}
        >
          Cancel registration
        </button>
        :
        Number(event.seats_left)>0?
          <button
            className="button-primary"
            onClick={()=>onRegister(event.event_id)}
          >
            Register now
          </button>
          :
          <span className="full-label">Fully booked</span>
      }

    </div>
  </article>;
}

// Dashboard
function Dashboard({setPage,note}) {

  const [data,setData]=useState(null);
  const [events,setEvents]=useState([]);
  const [passes,setPasses]=useState([]);

  const [search,setSearch]=useState('');
  const [category,setCategory]=useState('');
  const [dateMode,setDateMode]=useState('upcoming');

  async function load() {
    try {
      const [d,e,p]=await Promise.all([
        api('dashboard'),
        api('events'),
        api('passes')
      ]);

      setData(d.dashboard);
      setEvents(e.events);
      setPasses(p.passes);

    } catch(err) {
      note(err.message);
    }
  }

  useEffect(()=>{
    load();
  },[]);

  async function register(id) {
    try {
      const r=await registrationService.register(id);

      note('Registered successfully. Your pass code: '+r.pass_code);

      load();

    } catch(e) {
      note(e.message);
    }
  }

  async function cancel(id) {
    try {
      await registrationService.cancel(id);

      note('Registration cancelled.');

      load();

    } catch(e) {
      note(e.message);
    }
  }

  if(!data)
    return <p className="loading-text">Loading dashboard...</p>;

  const counts=data.counts||{};

  const filtered=events.filter(event=>
    new EventModel(event).matchesFilters({
      search,
      category,
      dateMode
    })
  ).slice(0,6);

  return <>
    <div className="stats-grid">

      <Stat label="Registered" value={counts.registered}/>
      <Stat label="Upcoming" value={counts.upcoming}/>
      <Stat label="Attended" value={counts.attended}/>
      <Stat label="Cancelled" value={counts.cancelled}/>

    </div>

    <section className="content-panel dashboard-events">

      <div className="section-heading">
        <div>
          <h2>Upcoming events</h2>
          <p>Discover events and reserve your place.</p>
        </div>

        <button
          className="button-primary"
          onClick={()=>setPage('events')}
        >
          Browse all events
        </button>
      </div>

      <EventFilters
        search={search}
        setSearch={setSearch}
        category={category}
        setCategory={setCategory}
        dateMode={dateMode}
        setDateMode={setDateMode}
      />

      <div className="event-grid">
        {filtered.map(e=>
          <EventCard
            key={e.event_id}
            event={e}
            registered={passes.find(p=>
              Number(p.event_id)===Number(e.event_id)&&
              p.status==='active'
            )}
            onRegister={register}
            onCancel={cancel}
          />
        )}
      </div>

      {filtered.length===0&&
        <div className="empty-state">
          <div className="empty-icon">◇</div>
          <b>No events found</b>
          <p>Try changing your search or filters.</p>
        </div>
      }

    </section>
  </>;
}

// Browse Events
function Browse({note}) {

  const [items,I]=useState([]);
  const [passes,P]=useState([]);

  const [search,S]=useState('');
  const [cat,C]=useState('');
  const [dateMode,D]=useState('all');

  async function load() {
    try {
      let a=await api('events');

      I(a.events);

      P(await registrationService.getMyPasses());

    } catch(e) {
      note(e.message);
    }
  }

  useEffect(()=>{
    load();
  },[]);

  async function join(id) {
    try {
      let r=await registrationService.register(id);

      note('Registered! Pass code: '+r.pass_code);

      load();

    } catch(e) {
      note(e.message);
    }
  }

  async function cancel(id) {
    try {
      await registrationService.cancel(id);

      note('Registration cancelled');

      load();

    } catch(e) {
      note(e.message);
    }
  }

  const filtered=items.filter(event=>
    new EventModel(event).matchesFilters({
      search,
      category:cat,
      dateMode
    })
  );

  return <section className="content-panel">

    <div className="section-heading">
      <div>
        <h2>Browse Events</h2>
        <p>Find an event and book your pass.</p>
      </div>

      <span className="result-count">
        {filtered.length} events
      </span>
    </div>

    <EventFilters
      search={search}
      setSearch={S}
      category={cat}
      setCategory={C}
      dateMode={dateMode}
      setDateMode={D}
    />

    <div className="event-grid">

      {filtered.map(e=>{
        let p=passes.find(x=>
          +x.event_id===+e.event_id&&
          x.status==='active'
        );

        return <EventCard
          key={e.event_id}
          event={e}
          registered={p}
          onRegister={join}
          onCancel={cancel}
        />;
      })}

    </div>

    {!filtered.length&&
      <div className="empty-state">
        <div className="empty-icon">◇</div>
        <b>No events found</b>
        <p>Try another category or date range.</p>
      </div>
    }

  </section>;
}

// My Passes
function Passes({note}) {
  let[p,P]=useState([]);

  async function load() {
    P((await api('passes')).passes);
  }

  useEffect(()=>{
    load();
  },[]);

  async function cancel(id) {
    try {
      await api('cancel','POST',{
        registration_id:id
      });

      note('Pass cancelled');

      load();

    } catch(e) {
      note(e.message);
    }
  }

  return <section className="panel">

    <h3>My passes</h3>

    {p.length?
      p.map(x=>
        <div className="row" key={x.registration_id}>

          <div>
            <b>{x.title}</b>
            <p>{x.event_date} · {x.location}</p>
            <small>
              Pass code: <b>{x.pass_code}</b> · {x.status}
            </small>
          </div>

          {x.status==='active'&&
            <button
              className="outline"
              onClick={()=>cancel(x.registration_id)}
            >
              Cancel
            </button>
          }

        </div>
      )
      :
      <p>No passes yet.</p>
    }

  </section>;
}

// Profile
function Profile({user,setUser,note}) {
  let[n,N]=useState(user.name);
  let[pw,W]=useState('');

  async function save(e) {
    e.preventDefault();

    try {
      await api('profile','POST',{
        name:n,
        password:pw
      });

      setUser({...user,name:n});
      W('');

      note('Profile updated');

    } catch(x) {
      note(x.message);
    }
  }

  return <form className="panel form" onSubmit={save}>

    <h3>My profile</h3>

    <label>Name
      <input
        required
        value={n}
        onChange={e=>N(e.target.value)}
      />
    </label>

    <label>Email
      <input disabled value={user.email}/>
    </label>

    <label>New password (optional)
      <input
        type="password"
        minLength="6"
        value={pw}
        onChange={e=>W(e.target.value)}
      />
    </label>

    <button className="primary">Save changes</button>

  </form>;
}

// Manage Events - Admin
function Manage({note}) {

  let[ev,E]=useState([]);

  let[f,F]=useState({
    title:'',
    description:'',
    category:'Workshop',
    event_date:'',
    location:'',
    seats:20
  });

  let[edit,Q]=useState(null);
  let[code,C]=useState('');

  async function load() {
    E((await api('admin_events')).events);
  }

  useEffect(()=>{
    load();
  },[]);

  async function save(e) {
    e.preventDefault();

    try {
      await api('save_event','POST',{
        ...f,
        event_id:edit
      });

      note('Event saved');

      F({
        title:'',
        description:'',
        category:'Workshop',
        event_date:'',
        location:'',
        seats:20
      });

      Q(null);

      load();

    } catch(x) {
      note(x.message);
    }
  }

  async function del(id) {
    if(confirm('Delete this event?')) {
      try {
        await api('delete_event','POST',{
          event_id:id
        });

        note('Event deleted');

        load();

      } catch(x) {
        note(x.message);
      }
    }
  }

  async function check(e) {
    e.preventDefault();

    try {
      await api('checkin','POST',{
        pass_code:code
      });

      C('');

      note('Attendance confirmed');

    } catch(x) {
      note(x.message);
    }
  }

  return <>

    <form className="panel form" onSubmit={save}>

      <h3>{edit?'Edit event':'Add event'}</h3>

      <label>Title
        <input
          required
          value={f.title}
          onChange={e=>F({...f,title:e.target.value})}
        />
      </label>

      <label>Description
        <textarea
          value={f.description}
          onChange={e=>F({...f,description:e.target.value})}
        />
      </label>

      <div className="two">

        <label>Category
          <select
            value={f.category}
            onChange={e=>F({...f,category:e.target.value})}
          >
            {['Workshop','Career','Technology','Other'].map(x=>
              <option key={x} value={x}>{x}</option>
            )}
          </select>
        </label>

        <label>Date
          <input
            type="date"
            required
            value={f.event_date}
            onChange={e=>F({...f,event_date:e.target.value})}
          />
        </label>

      </div>

      <div className="two">

        <label>Location
          <input
            required
            value={f.location}
            onChange={e=>F({...f,location:e.target.value})}
          />
        </label>

        <label>Seats
          <input
            type="number"
            min="1"
            required
            value={f.seats}
            onChange={e=>F({...f,seats:e.target.value})}
          />
        </label>

      </div>

      <button className="primary">
        {edit?'Update event':'Add event'}
      </button>

      {edit&&
        <button
          type="button"
          className="outline"
          onClick={()=>{
            Q(null);
            F({
              title:'',
              description:'',
              category:'Workshop',
              event_date:'',
              location:'',
              seats:20
            });
          }}
        >
          Cancel edit
        </button>
      }

    </form>

    <form className="panel form" onSubmit={check}>

      <h3>Confirm attendance</h3>

      <input
        placeholder="Pass code EP-XXXXXX"
        value={code}
        onChange={e=>C(e.target.value)}
        required
      />

      <button className="primary">Check in</button>

    </form>

    <section className="panel">

      <h3>All events</h3>

      {ev.map(e=>
        <div className="row" key={e.event_id}>

          <div>
            <b>{e.title}</b>
            <p>
              {e.event_date} · {e.location} · {e.seats_left} seats left
            </p>
          </div>

          <button
            className="outline"
            onClick={()=>{
              Q(e.event_id);
              F({...e});
            }}
          >
            Edit
          </button>

          <button
            className="danger"
            onClick={()=>del(e.event_id)}
          >
            Delete
          </button>

        </div>
      )}

    </section>

  </>;
}

// Users & Statistics
function Users({note}) {

  let[d,D]=useState(null);

  async function load() {
    D(await api('admin_users'));
  }

  useEffect(()=>{
    load();
  },[]);

  async function update(id,field,value) {
    try {
      await api('update_user','POST',{
        user_id:id,
        field,
        value
      });

      note('User updated');

      load();

    } catch(e) {
      note(e.message);
    }
  }

  async function del(id) {
    if(confirm('Delete user?')) {
      try {
        await api('delete_user','POST',{
          user_id:id
        });

        load();

        note('User deleted');

      } catch(e) {
        note(e.message);
      }
    }
  }

  if(!d)
    return <p>Loading...</p>;

  return <>

    <div className="stats">

      <Stat label="Users" value={d.stats.users}/>
      <Stat label="Events" value={d.stats.events}/>
      <Stat label="Registrations" value={d.stats.registrations}/>

    </div>

    <section className="panel">

      <h3>Registrations by event</h3>

      {d.stats.by_event.map(x=>
        <div className="row" key={x.title}>
          {x.title}
          <b>{x.total}</b>
        </div>
      )}

    </section>

    <section className="panel">

      <h3>Users</h3>

      {d.users.map(u=>
        <div className="row" key={u.user_id}>

          <div>
            <b>{u.name}</b>
            <p>{u.email}</p>
          </div>

          <select
            value={u.role}
            onChange={e=>update(u.user_id,'role',e.target.value)}
          >
            <option value="user">User</option>
            <option value="admin">Admin</option>
          </select>

          <select
            value={u.status}
            onChange={e=>update(u.user_id,'status',e.target.value)}
          >
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>

          {u.role!=='admin'&&
            <button
              className="danger"
              onClick={()=>del(u.user_id)}
            >
              Delete
            </button>
          }

        </div>
      )}

    </section>

  </>;
}

// Start Application
ReactDOM.createRoot(
  document.getElementById('root')
).render(<App/>);
